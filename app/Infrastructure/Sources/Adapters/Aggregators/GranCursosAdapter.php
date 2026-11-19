<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\Aggregators;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\OrgaoClassifier;
use App\Domain\Normalization\TextNormalizer;
use App\Infrastructure\Sources\Adapters\AbstractHtmlAdapter;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Blog do Gran Cursos (blog.grancursosonline.com.br) — notícias de concursos.
 *
 * Listagem: o feed RSS (páginas 1 e 2). Cada notícia traz como categorias o estado ("Maranhão",
 * "Nacional") e a situação ("edital publicado", "banca definida", "autorizado"...). Entram as
 * notícias de um estado configurado (ou nacionais) que têm etiqueta de situação: as demais
 * são dicas e matérias de carreira, não concursos.
 * Detalhe: a matéria. Cargos, vagas e salários costumam estar em tabelas, que viram itens de
 * lista para o NewsTextExtractor; tabelas da seção do concurso anterior ficam de fora.
 *
 * robots.txt (verificado em 19/11/2026) proíbe PDFs, busca e parâmetros de rastreamento; o feed e
 * as matérias são permitidos.
 */
class GranCursosAdapter extends AbstractHtmlAdapter
{
    private const int FEED_PAGES = 2;

    /** Etiqueta de situação do blog → status do concurso. */
    private const array STATUS = [
        'edital publicado' => ConcursoStatus::EditalPublicado,
        'inscricoes abertas' => ConcursoStatus::InscricoesAbertas,
        'banca definida' => ConcursoStatus::BancaDefinida,
        'autorizado' => ConcursoStatus::Autorizado,
        'banca em definicao' => ConcursoStatus::Autorizado,
        'em andamento' => null,
        'previsto' => ConcursoStatus::Previsto,
        'solicitado' => ConcursoStatus::Previsto,
    ];

    private const array UFS = [
        'acre' => 'AC', 'alagoas' => 'AL', 'amapa' => 'AP', 'amazonas' => 'AM', 'bahia' => 'BA', 'ceara' => 'CE',
        'distrito federal' => 'DF', 'espirito santo' => 'ES', 'goias' => 'GO', 'maranhao' => 'MA', 'mato grosso' => 'MT',
        'mato grosso do sul' => 'MS', 'minas gerais' => 'MG', 'para' => 'PA', 'paraiba' => 'PB', 'parana' => 'PR',
        'pernambuco' => 'PE', 'piaui' => 'PI', 'rio de janeiro' => 'RJ', 'rio grande do norte' => 'RN',
        'rio grande do sul' => 'RS', 'rondonia' => 'RO', 'roraima' => 'RR', 'santa catarina' => 'SC',
        'sao paulo' => 'SP', 'sergipe' => 'SE', 'tocantins' => 'TO',
    ];

    /**
     * Manchetes de produto ou evento do próprio blog que vêm com etiqueta de situação ("Concurso CFS 2:
     * participe da Revisão de Véspera") e programas que não são concurso público (residência com bolsa).
     */
    private const string NOT_A_CONTEST = '/revisao de vespera|aulao|simulado|maratona|webinar|\blive\b|gabarito comentado|participe d|curso gratuito|desconto|black friday|residencia|bolsa de/';

    /** Seções da matéria que falam de outro concurso. */
    private const string PREVIOUS = '/ultimo concurso|concurso anterior|edital anterior|ultimo edital/';

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $seen = [];
        for ($page = 1; $page <= self::FEED_PAGES; $page++) {
            $result = $this->fetchListingPage($this->baseUrl() . '/feed/' . ($page > 1 ? "?paged={$page}" : ''));
            if ($result === null) {
                break;
            }
            foreach ($this->parseListing($result->body, $this->ufs()) as $item) {
                if (! isset($seen[$item->url])) {
                    $seen[$item->url] = true;
                    yield $item;
                }
            }
        }
    }

    /**
     * @param  list<string>  $ufs
     * @return list<RawItem>
     */
    public function parseListing(string $rss, array $ufs): array
    {
        $feed = new Crawler();
        $feed->addXmlContent($rss);
        $items = [];
        $feed->filterXPath('//channel/item')->each(function (Crawler $node) use (&$items, $ufs): void {
            $categories = $node->filterXPath('descendant::category')->each(static fn(Crawler $c) => TextNormalizer::normalize($c->text()));
            $status = array_values(array_intersect($categories, array_keys(self::STATUS)));
            $title = trim($node->filterXPath('descendant::title')->text(''));
            if ($status === [] || preg_match(self::NOT_A_CONTEST, TextNormalizer::normalize($title))) {
                return; // dica, matéria de carreira, curso ou evento: não é um concurso
            }
            $estados = array_values(array_filter(array_map(static fn(string $c) => self::UFS[$c] ?? null, $categories)));
            $nacional = in_array('nacional', $categories, true);
            $uf = count($estados) === 1 ? $estados[0] : null;
            if ($uf === null ? ! $nacional : ! in_array($uf, $ufs, true)) {
                return;
            }

            $url = trim($node->filterXPath('descendant::link')->text(''));
            $items[] = new RawItem(
                url: $url,
                title: $title,
                externalId: trim((string) parse_url($url, PHP_URL_PATH), '/'),
                uf: $uf,
                meta: ['situacao' => $status[0], 'publicado' => trim($node->filterXPath('descendant::pubDate')->text(''))],
            );
        });

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $result = $this->http->get($item->url);

        return $this->parseDetail($this->crawler($result), $item, $this->today(), $result->hash, $result->path);
    }

    public function parseDetail(Crawler $page, RawItem $item, CarbonImmutable $today, ?string $rawHash = null, ?string $rawPath = null): RawConcurso
    {
        $article = $page->filter('article#content')->first();
        $root = $article->count() > 0 ? $article : $page;

        $headline = $this->text($page, 'h1') ?? $item->title;
        $publishedRaw = $this->attr($page, 'meta[property="article:published_time"]', 'content')
            ?? ($item->meta['publicado'] ?? null);
        $publishedAt = is_string($publishedRaw) && $publishedRaw !== '' ? CarbonImmutable::parse($publishedRaw) : null;

        $news = $this->extractor->extract($this->blocksWithTables($root), $publishedAt ?? $today);
        $cargos = self::applyGroupSalaries($news->cargos);

        $orgao = OrgaoClassifier::displayName(self::orgaoFromHeadline($headline));
        $municipio = OrgaoClassifier::municipioFromNome($orgao);
        $esfera = OrgaoClassifier::esfera($orgao) ?? ($municipio !== null ? Esfera::Municipal : ($item->uf === null ? Esfera::Federal : null));
        $statusHint = TitleSignals::status($headline) ?? (self::STATUS[(string) ($item->meta['situacao'] ?? '')] ?? null);

        return new RawConcurso(
            url: $item->url,
            titulo: $headline,
            orgaoNome: $orgao,
            uf: $item->uf,
            municipioNome: $municipio,
            esfera: $esfera,
            statusHint: $statusHint,
            tipo: TitleSignals::tipo($headline . ' ' . $news->text),
            numeroEdital: $news->numeroEdital,
            ano: $publishedAt?->year,
            inscricaoInicio: $news->inscricaoInicio,
            inscricaoFim: $news->inscricaoFim,
            dataProva: $news->dataProva,
            taxaMin: $news->taxaMin,
            taxaMax: $news->taxaMax,
            salarioFaixa: $news->salarioFaixa,
            escolaridades: $news->escolaridades,
            cargos: $cargos,
            texto: $news->text,
            publishedAt: $publishedAt,
            confianca: $cargos === [] ? 0.6 : 0.75,
            retificacao: TitleSignals::isRetificacao($headline),
            externalId: $item->externalId,
            rawHash: $rawHash,
            rawPath: $rawPath,
        );
    }

    /**
     * "Concurso Seduc MA oferta 2.170 vagas + CR; R$ 3,8 mil!" → "Seduc MA": o órgão vem antes do
     * verbo da manchete (o blog não tem um campo de órgão).
     */
    public static function orgaoFromHeadline(string $headline): string
    {
        $h = trim((string) preg_replace('/^(concursos?|processo seletivo|seletivo)\s+/iu', '', trim($headline)));
        $h = (string) preg_replace('/\s+\d{4}\b.*$/u', '', $h); // "SES RJ 2026: ..." → "SES RJ"
        $h = (string) preg_replace('/\s*[:;!].*$/u', '', $h);
        $h = (string) preg_replace('/\s+(oferta|abre|publica|tem|terá|divulga|define|anuncia|autoriza|é autorizado|está|prevê|aprova|recebe|sai)\b.*$/iu', '', $h);

        return trim($h) !== '' ? trim($h) : $headline;
    }

    /**
     * "Professor — todas as áreas de atuação (R$ 3.836,25)" não é um cargo: é o salário dos cargos
     * "Professor — Arte", "Professor — Biologia"... Aplica a quem ainda não tem salário e descarta a linha.
     *
     * @param  list<RawCargo>  $cargos
     * @return list<RawCargo>
     */
    public static function applyGroupSalaries(array $cargos): array
    {
        $groups = [];
        foreach ($cargos as $i => $cargo) {
            if (preg_match('/^(?<grupo>.+?)\s+—\s+tod[oa]s\s+(?:as|os)\s+/iu', $cargo->nome, $m) && $cargo->salario !== null) {
                $groups[TextNormalizer::normalize($m['grupo'])] = $cargo;
                unset($cargos[$i]);
            }
        }
        if ($groups === []) {
            return array_values($cargos);
        }

        return array_values(array_map(static function (RawCargo $cargo) use ($groups): RawCargo {
            $grupo = TextNormalizer::normalize((string) strstr($cargo->nome, ' — ', true));
            $source = $groups[$grupo] ?? null;

            return $source === null || $cargo->salario !== null
                ? $cargo
                : $cargo->with(salario: $source->salario);
        }, $cargos));
    }

    /**
     * Blocos do texto, com as linhas das tabelas de cargos (cargo e vagas ou vencimento) como itens
     * de lista: "Professor — Arte (79 vagas)", "Professor — todas as áreas (R$ 3.836,25)".
     * Tabelas da seção do concurso anterior ficam de fora.
     *
     * @return list<array{type: string, text: string}>
     */
    private function blocksWithTables(Crawler $root): array
    {
        $blocks = [];
        $previous = false;
        $root->children()->each(function (Crawler $node) use (&$blocks, &$previous): void {
            $tag = $node->nodeName();
            $text = trim((string) preg_replace('/\s+/u', ' ', $node->text('', true)));
            if (in_array($tag, ['h2', 'h3', 'h4'], true)) {
                $previous = (bool) preg_match(self::PREVIOUS, TextNormalizer::normalize($text));
                $blocks[] = ['type' => 'h', 'text' => $text];

                return;
            }
            if ($previous || in_array($tag, ['section', 'hr', 'div'], true)) {
                return;
            }
            if ($tag === 'figure' && $node->filter('table')->count() > 0) {
                array_push($blocks, ...$this->tableBlocks($node->filter('table')->first()));

                return;
            }
            if ($tag === 'ul' || $tag === 'ol') {
                // Índice da matéria ("Resumo do concurso", "Situação atual"): a maioria dos itens são
                // links para âncoras da própria página (os demais, chamadas para os cursos).
                $items = $node->filter('li');
                if ($items->count() > 0 && $node->filter('li a[href^="#"]')->count() * 2 > $items->count()) {
                    return;
                }
                $items->each(function (Crawler $li) use (&$blocks): void {
                    $blocks[] = ['type' => 'li', 'text' => trim((string) preg_replace('/\s+/u', ' ', $li->text('', true)))];
                });

                return;
            }
            if ($text !== '') {
                $blocks[] = ['type' => 'p', 'text' => $text];
            }
        });

        return $blocks;
    }

    /** @return list<array{type: string, text: string}> */
    private function tableBlocks(Crawler $table): array
    {
        $rows = $table->filter('tr')->each(static fn(Crawler $r) => $r->filter('th, td')->each(
            static fn(Crawler $c) => trim((string) preg_replace('/\s+/u', ' ', $c->text('', true))),
        ));
        if (count($rows) < 2) {
            return [];
        }
        $header = array_map(static fn(string $h) => TextNormalizer::normalize($h), $rows[0]);
        $cargoCol = self::column($header, '/^cargos?\b|especialidade|funcao/');
        $vagasCol = self::column($header, '/vagas/');
        $salarioCol = self::column($header, '/vencimento|remuneracao|salario/');
        if ($cargoCol === null || ($vagasCol === null && $salarioCol === null)) {
            return [];
        }

        $blocks = [['type' => 'h', 'text' => 'Cargos e vagas']];
        foreach (array_slice($rows, 1) as $row) {
            // Travessão comum vira o longo: "Professor – Arte" não deve ser lido como "cargo – escolaridade".
            $nome = str_replace(' – ', ' — ', $row[$cargoCol] ?? '');
            if ($nome === '' || preg_match('/^total\b/iu', $nome)) {
                continue;
            }
            $det = array_values(array_filter([
                $vagasCol !== null && preg_match('/^\d[\d.]*$/', $row[$vagasCol] ?? '') ? ($row[$vagasCol] . ' vagas') : null,
                $salarioCol !== null && str_contains($row[$salarioCol] ?? '', 'R$') ? $row[$salarioCol] : null,
            ]));
            $blocks[] = ['type' => 'li', 'text' => $det === [] ? $nome : $nome . ' (' . implode(', ', $det) . ')'];
        }

        return $blocks;
    }

    /** @param  list<string>  $header */
    private static function column(array $header, string $pattern): ?int
    {
        foreach ($header as $i => $h) {
            if (preg_match($pattern, $h)) {
                return $i;
            }
        }

        return null;
    }
}
