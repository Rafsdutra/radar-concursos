<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\Aggregators;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\EscolaridadeParser;
use App\Domain\Normalization\MoneyParser;
use App\Domain\Normalization\OrgaoClassifier;
use App\Domain\Normalization\PtDateParser;
use App\Domain\Normalization\SalaryInfo;
use App\Infrastructure\Sources\Adapters\AbstractHtmlAdapter;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * PCI Concursos (www.pciconcursos.com.br).
 *
 * Listagem: páginas regionais (/concursos/sul/, /concursos/nordeste/...), com um card por
 * concurso (órgão, UF, vagas, salário máximo, escolaridades e prazo de inscrição).
 * Detalhe: a notícia (/noticias/...), de onde vêm cargos, faixa salarial e datas.
 *
 * robots.txt (verificado em 11/2026) permite /concursos/ e /noticias/ e proíbe /pdf/ e *.php.
 * Os links para o edital ficam atrás de uma verificação de segurança (captcha) e NÃO são
 * coletados; o edital deve vir das bancas ou do cadastro manual.
 */
class PciConcursosAdapter extends AbstractHtmlAdapter
{
    private const array REGIOES = [
        'PR' => 'sul', 'SC' => 'sul', 'RS' => 'sul',
        'MA' => 'nordeste', 'PI' => 'nordeste', 'CE' => 'nordeste', 'RN' => 'nordeste', 'PB' => 'nordeste',
        'PE' => 'nordeste', 'AL' => 'nordeste', 'SE' => 'nordeste', 'BA' => 'nordeste',
        'SP' => 'sudeste', 'RJ' => 'sudeste', 'MG' => 'sudeste', 'ES' => 'sudeste',
        'DF' => 'centrooeste', 'GO' => 'centrooeste', 'MT' => 'centrooeste', 'MS' => 'centrooeste',
        'AC' => 'norte', 'AM' => 'norte', 'AP' => 'norte', 'PA' => 'norte', 'RO' => 'norte', 'RR' => 'norte', 'TO' => 'norte',
    ];

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $ufs = $this->ufs();
        $regioes = array_values(array_unique(array_filter(array_map(static fn(string $uf) => self::REGIOES[$uf] ?? null, $ufs))));
        $seen = [];

        foreach ($regioes as $regiao) {
            $result = $this->fetchListingPage("{$this->baseUrl()}/concursos/{$regiao}/");
            if ($result === null) {
                continue;
            }
            foreach ($this->parseListing($this->crawler($result), $ufs) as $item) {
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
    public function parseListing(Crawler $page, array $ufs): array
    {
        $items = [];
        $page->filter('#concursos div.na, #concursos div.ea, #concursos div.da')->each(function (Crawler $card) use (&$items, $ufs): void {
            $link = $card->filter('.ca a')->first();
            if ($link->count() === 0) {
                return;
            }
            $url = (string) ($card->attr('data-url') ?: $link->attr('href'));
            $uf = mb_strtoupper(trim((string) $this->text($card, '.cc')));
            if ($url === '' || ! in_array($uf, $ufs, true)) {
                return;
            }

            $cdParts = $this->cdParts($card);

            $items[] = new RawItem(
                url: $url,
                title: trim((string) ($link->attr('title') ?: $link->text())),
                externalId: basename((string) parse_url($url, PHP_URL_PATH)),
                uf: $uf,
                meta: [
                    'orgao' => trim($link->text('', true)),
                    'vagas_texto' => $cdParts[0] ?? null,
                    'cargos_texto' => $cdParts[1] ?? null,
                    'escolaridade_texto' => $cdParts[2] ?? null,
                    'prazo_texto' => $this->text($card, '.ce'),
                    'tipo_card' => (string) $card->attr('class'),
                ],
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
        $article = $page->filter('article#noticia');
        $root = $article->count() > 0 ? $article : $page;
        $body = $root->filter('[itemprop="articleBody"]');
        $headline = $this->text($root, 'h1') ?? $item->title;
        $resumo = $this->text($root, '.description');
        $publishedRaw = $this->attr($root, 'abbr.published', 'title');
        $publishedAt = $publishedRaw !== null ? CarbonImmutable::parse($publishedRaw) : null;

        $news = $this->extractor->extract(
            $body->count() > 0 ? $this->blocks($body) : [],
            $publishedAt ?? $today,
        );

        $meta = $item->meta;
        $orgao = OrgaoClassifier::displayName((string) ($meta['orgao'] ?? $item->title));
        [$prazoInicio, $prazoFim, $prazoHint] = $this->parsePrazo((string) ($meta['prazo_texto'] ?? ''), $today);
        $listSalary = MoneyParser::parse((string) ($meta['vagas_texto'] ?? ''));

        $cargos = $news->cargos;
        $cargosTexto = trim((string) ($meta['cargos_texto'] ?? ''));
        if ($cargos === [] && $cargosTexto !== '' && ! preg_match('/v[aá]rios cargos/iu', $cargosTexto)) {
            foreach (preg_split('/\s*,\s*/u', $cargosTexto) ?: [] as $nome) {
                if ($nome !== '') {
                    $cargos[] = new RawCargo(nome: $nome);
                }
            }
        }

        $escolaridades = EscolaridadeParser::parseMany((string) ($meta['escolaridade_texto'] ?? ''));
        if ($escolaridades === []) {
            $escolaridades = $news->escolaridades;
        }

        // A data da listagem é mantida pelo site (reaberturas/prorrogações); o texto da notícia completa o início.
        $fim = $prazoFim ?? $news->inscricaoFim;
        $inicio = $prazoInicio ?? (($news->inscricaoFim === null || $news->inscricaoFim->equalTo($fim)) ? $news->inscricaoInicio : null);

        $statusHint = $prazoHint ?? TitleSignals::status($headline);
        $municipio = OrgaoClassifier::municipioFromNome($orgao);
        $esfera = OrgaoClassifier::esfera($orgao) ?? ($municipio !== null ? Esfera::Municipal : null);

        return new RawConcurso(
            url: $item->url,
            titulo: $headline,
            orgaoNome: $orgao,
            uf: $item->uf,
            municipioNome: $municipio,
            esfera: $esfera,
            statusHint: $statusHint,
            tipo: TitleSignals::tipo($headline . ' ' . $resumo),
            numeroEdital: $news->numeroEdital,
            ano: $publishedAt?->year,
            inscricaoInicio: $inicio,
            inscricaoFim: $fim,
            dataProva: $news->dataProva,
            taxaMin: $news->taxaMin,
            taxaMax: $news->taxaMax,
            vagasTotal: $this->vagas((string) ($meta['vagas_texto'] ?? '')),
            salarioFaixa: $this->bestSalary($news->salarioFaixa, $listSalary),
            escolaridades: $escolaridades,
            cargos: $cargos,
            resumo: $resumo,
            texto: $news->text,
            publishedAt: $publishedAt,
            confianca: $cargos === [] ? 0.6 : 0.8,
            retificacao: TitleSignals::isRetificacao($headline),
            externalId: $item->externalId,
            rawHash: $rawHash,
            rawPath: $rawPath,
        );
    }

    /**
     * Texto do prazo no card: "24/11/2026", "Prorrogado até 24/11/2026", "Reaberto até 24/11/2026",
     * "16 a 24/11/2026", "14/11 a 24/11/2026", "Suspenso".
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null, 2: ConcursoStatus|null}
     */
    public function parsePrazo(string $text, CarbonImmutable $today): array
    {
        $t = trim($text);
        if ($t === '') {
            return [null, null, null];
        }
        if (preg_match('/suspens/iu', $t)) {
            return [null, null, ConcursoStatus::Suspenso];
        }
        if (preg_match('/cancelad/iu', $t)) {
            return [null, null, ConcursoStatus::Cancelado];
        }
        if (preg_match('/previst/iu', $t)) {
            return [null, null, ConcursoStatus::Previsto];
        }

        [$inicio, $fim] = PtDateParser::parseRange($t, $today);
        if ($fim !== null) {
            return [$inicio, $fim, null];
        }

        return [null, PtDateParser::parse($t, $today), null];
    }

    /** @return list<string> partes do bloco ".cd": [vagas e salário, cargos, escolaridade] */
    private function cdParts(Crawler $card): array
    {
        $cd = $card->filter('.cd');
        if ($cd->count() === 0) {
            return [];
        }
        $parts = preg_split('/<br\s*\/?>/i', $cd->html()) ?: [];

        return array_values(array_filter(array_map(
            static fn(string $p) => trim(html_entity_decode(strip_tags($p), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            $parts,
        ), static fn(string $p) => $p !== ''));
    }

    private function vagas(string $text): ?int
    {
        return preg_match('/(\d[\d.]*)\s+vagas?/iu', $text, $m) ? (int) str_replace('.', '', $m[1]) : null;
    }

    private function bestSalary(?SalaryInfo $fromText, SalaryInfo $fromListing): ?SalaryInfo
    {
        if ($fromText !== null && ! $fromText->isUnknown()) {
            // O máximo da listagem é confiável; completa a faixa do texto se faltar.
            if ($fromText->max === null && $fromListing->max !== null && $fromText->min !== null) {
                return new SalaryInfo(min: $fromText->min, max: $fromListing->max, text: $fromText->text);
            }

            return $fromText;
        }

        return $fromListing->isUnknown() ? null : $fromListing;
    }
}
