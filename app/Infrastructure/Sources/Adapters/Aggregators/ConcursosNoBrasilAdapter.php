<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\Aggregators;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\OrgaoClassifier;
use App\Infrastructure\Sources\Adapters\AbstractHtmlAdapter;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Concursos no Brasil (concursosnobrasil.com).
 *
 * Listagem: /concursos/{uf}/ — tabela com órgão, nº de vagas e a marca "previsto".
 * Inclui concursos federais com vagas na UF (URL fora de /concursos/{uf}/).
 * Detalhe: a matéria, com cargos em prosa, datas, salários e link para a banca.
 *
 * robots.txt (verificado em 11/2026) só proíbe /wp-admin/.
 */
class ConcursosNoBrasilAdapter extends AbstractHtmlAdapter
{
    private const array EXCLUDE = ['.related-post', '.article-footer', '.entry-info', '.newsletter-container', '.box-container', 'nav', '.continua'];

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $seen = [];
        foreach ($this->ufs() as $uf) {
            $result = $this->fetchListingPage("{$this->baseUrl()}/concursos/" . mb_strtolower($uf) . '/');
            if ($result === null) {
                continue;
            }
            foreach ($this->parseListing($this->crawler($result), $uf) as $item) {
                if (! isset($seen[$item->url])) {
                    $seen[$item->url] = true;
                    yield $item;
                }
            }
        }
    }

    /** @return list<RawItem> */
    public function parseListing(Crawler $page, string $uf): array
    {
        $items = [];
        $table = $page->filter('main#conteudo > table')->first();
        if ($table->count() === 0) {
            $table = $page->filter('main table')->first();
        }

        $table->filter('tbody tr')->each(function (Crawler $row) use (&$items, $uf): void {
            $link = $row->filter('td a')->first();
            if ($link->count() === 0) {
                return;
            }
            $url = (string) $link->attr('href');
            if (! str_contains($url, 'concursosnobrasil.com')) {
                return;
            }

            $ufPath = preg_match('#/concursos/([a-z]{2})/#', $url, $m) ? mb_strtoupper($m[1]) : null;
            // Matéria de outra UF listada como relacionada: ignora.
            if ($ufPath !== null && $ufPath !== $uf && $ufPath !== 'BR') {
                return;
            }

            $items[] = new RawItem(
                url: $url,
                title: trim((string) ($link->attr('title') ?: $link->text())),
                externalId: trim((string) parse_url($url, PHP_URL_PATH), '/'),
                // Sem UF no caminho = matéria nacional (órgão federal); a UF da página indica lotação.
                uf: $ufPath === 'BR' ? null : $ufPath,
                meta: [
                    'orgao' => trim($link->text('', true)),
                    'vagas_texto' => $this->text($row, 'td.center'),
                    'previsto' => $row->filter('.label-previsto')->count() > 0,
                    'uf_pagina' => $uf,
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
        $article = $page->filter('main article')->first();
        $root = $article->count() > 0 ? $article : $page;
        $classes = (string) $root->attr('class');

        $headline = $this->text($root, 'h1') ?? $item->title;
        $resumo = $this->text($root, '.entry-summary');
        $publishedRaw = $this->attr($page, 'meta[property="article:published_time"]', 'content')
            ?? $this->attr($root, 'time', 'datetime');
        $publishedAt = $publishedRaw !== null ? CarbonImmutable::parse($publishedRaw) : null;

        $blocks = array_values(array_filter(
            $this->blocks($root, self::EXCLUDE),
            static fn(array $b) => ! str_contains($b['text'], 'continua depois da publicidade'),
        ));
        $news = $this->extractor->extract($blocks, $publishedAt ?? $today);

        // Links externos da matéria (portal da banca, edital)
        $links = [];
        $root->filter('a[href]')->each(function (Crawler $a) use (&$links): void {
            if ($a->closest(implode(', ', self::EXCLUDE)) !== null) {
                return;
            }
            $href = (string) $a->attr('href');
            if (str_starts_with($href, 'http') && ! str_contains($href, 'concursosnobrasil.com')) {
                $links[] = $href;
            }
        });
        $links = array_values(array_unique($links));
        $urlEdital = null;
        foreach ($links as $l) {
            if (preg_match('/\.pdf(\?|$)/i', $l)) {
                $urlEdital = $l;
                break;
            }
        }

        $orgao = OrgaoClassifier::displayName((string) ($item->meta['orgao'] ?? $headline));
        // Matéria sem UF no caminho: ver ufFromCategories(); nacionais (IBGE, INSS...) ficam sem UF.
        $uf = $item->uf ?? $this->ufFromCategories($classes, (string) ($item->meta['uf_pagina'] ?? ''));
        $municipio = OrgaoClassifier::municipioFromNome($orgao);
        $esfera = OrgaoClassifier::esfera($orgao) ?? ($municipio !== null ? Esfera::Municipal : null);
        if ($uf === null && $esfera === null) {
            $esfera = Esfera::Federal; // matéria nacional
        }

        $previsto = (bool) ($item->meta['previsto'] ?? false) || str_contains($classes, 'category-previstos');
        $statusHint = TitleSignals::status($headline);
        if ($previsto && ($statusHint === null || $statusHint === ConcursoStatus::EditalPublicado)) {
            $statusHint = ConcursoStatus::Previsto;
        }

        return new RawConcurso(
            url: $item->url,
            titulo: $headline,
            orgaoNome: $orgao,
            uf: $uf,
            municipioNome: $municipio,
            esfera: $esfera,
            statusHint: $statusHint,
            tipo: TitleSignals::tipo($headline . ' ' . $resumo),
            numeroEdital: $news->numeroEdital,
            ano: $publishedAt?->year,
            urlEdital: $urlEdital,
            urlInscricao: $links[0] ?? null,
            inscricaoInicio: $news->inscricaoInicio,
            inscricaoFim: $news->inscricaoFim,
            dataProva: $news->dataProva,
            taxaMin: $news->taxaMin,
            taxaMax: $news->taxaMax,
            vagasTotal: $this->vagas((string) ($item->meta['vagas_texto'] ?? '')),
            salarioFaixa: $news->salarioFaixa,
            escolaridades: $news->escolaridades,
            cargos: $news->cargos,
            links: $links,
            resumo: $resumo,
            texto: $news->text,
            publishedAt: $publishedAt,
            confianca: $news->cargos === [] ? 0.6 : 0.75,
            retificacao: TitleSignals::isRetificacao($headline),
            externalId: $item->externalId,
            rawHash: $rawHash,
            rawPath: $rawPath,
        );
    }

    private function vagas(string $text): ?int
    {
        return preg_match('/^\s*(\d[\d.]*)\s*$/', $text, $m) ? (int) str_replace('.', '', $m[1]) : null;
    }

    /**
     * UF pelas categorias do artigo. Matérias nacionais ficam em todas as 27 categorias → null.
     * Uma categoria → ela; poucas (ex.: "PGE RS" em DF e RS) → a UF da página, se estiver entre elas.
     */
    private function ufFromCategories(string $classes, string $ufPagina): ?string
    {
        if (! preg_match_all('/\bcategory-([a-z]{2})\b/', $classes, $m)) {
            return null;
        }
        $ufs = array_values(array_map('mb_strtoupper', array_diff($m[1], ['br'])));

        return match (true) {
            count($ufs) === 1 => $ufs[0],
            count($ufs) <= 3 && in_array($ufPagina, $ufs, true) => $ufPagina,
            default => null,
        };
    }
}
