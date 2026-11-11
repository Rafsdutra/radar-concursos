<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\Bancas;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Normalization\PtDateParser;
use App\Domain\Normalization\TextNormalizer;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Fundação Sousândrade (fsadu.org.br / fsaduconcursos.org.br) — banca do MA.
 *
 * Listagem: cards da página inicial apontando para fsaduconcursos.org.br/c/{id}/info.php.
 * Detalhe: cabeçalho do info.php (órgão, concurso, edital) + publicacoes.php (tabela de PDFs
 * com data). Concursos sem publicação nos últimos N dias (max_age_days) são ignorados.
 *
 * robots.txt (verificado em 11/2026): "Allow: /" para agentes genéricos (Content-Signal
 * search=yes, ai-train=no) nos dois domínios.
 */
class SousandradeAdapter extends AbstractBancaAdapter
{
    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $result = $this->fetchListingPage($this->baseUrl() . '/');
        if ($result === null) {
            return [];
        }

        return $this->parseListing($this->crawler($result));
    }

    /** @return list<RawItem> */
    public function parseListing(Crawler $page): array
    {
        $items = [];
        $page->filter('a[href*="fsaduconcursos.org.br/c/"]')->each(function (Crawler $a) use (&$items): void {
            $url = (string) $a->attr('href');
            if (! preg_match('#/c/(\d+)/info\.php#', $url, $m) || isset($items[$m[1]])) {
                return;
            }
            $title = $this->text($a, '.elementor-heading-title') ?? trim($a->text('', true));
            $items[$m[1]] = new RawItem(url: $url, title: $title, externalId: $m[1], uf: 'MA');
        });

        return array_values($items);
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $info = $this->http->get($item->url);
        $pub = $this->http->get((string) preg_replace('#info\.php.*$#', 'publicacoes.php', $item->url));

        return $this->parseDetail($this->crawler($info), $this->crawler($pub), $item, $info->hash, $info->path);
    }

    public function parseDetail(Crawler $info, Crawler $publicacoes, RawItem $item, ?string $rawHash = null, ?string $rawPath = null): RawConcurso
    {
        $header = $info->filter('table.tabhdr table td')->each(fn(Crawler $td) => trim((string) preg_replace('/\s+/u', ' ', $td->text('', true))));
        $header = array_values(array_filter($header, static fn(string $t) => $t !== ''));
        $orgao = self::titleCase($header[0] ?? $item->title);
        $concurso = $header[1] ?? $item->title;
        $edital = $header[2] ?? '';

        $links = [];
        $latest = null;
        $publicacoes->filter('table tr')->each(function (Crawler $tr) use (&$links, &$latest): void {
            $a = $tr->filter('td.publ a[href]');
            if ($a->count() === 0) {
                return;
            }
            $date = PtDateParser::parse(trim($tr->filter('td')->last()->text('', true)), $this->today());
            if ($date !== null && ($latest === null || $date->gt($latest))) {
                $latest = $date;
            }
            $links[] = ['url' => (string) $a->first()->link()->getUri(), 'title' => trim($a->first()->text('', true))];
        });

        $maxAge = (int) ($this->config['max_age_days'] ?? 150);
        if ($latest instanceof CarbonImmutable && $latest->lt($this->today()->subDays($maxAge))) {
            throw new SkipItemException("Sem publicações nos últimos {$maxAge} dias");
        }
        // A tabela lista do mais antigo para o mais novo: o edital de abertura vem primeiro.
        [$documents] = $this->documents($links);
        $abertura = null;
        foreach ($documents as $d) {
            if ($d->tipo->value === 'edital') {
                $abertura = $d->url;
                break;
            }
        }

        $municipio = preg_match('/(?:munic[íi]pio|prefeitura municipal|c[âa]mara municipal) de (.+)$/iu', $orgao, $m) ? trim($m[1]) : null;

        return new RawConcurso(
            url: $item->url,
            titulo: self::titleCase($concurso),
            orgaoNome: $orgao,
            uf: 'MA',
            municipioNome: $municipio,
            tipo: str_contains(TextNormalizer::normalize($concurso), 'seletivo') ? 'processo_seletivo' : 'concurso_publico',
            numeroEdital: preg_match('/n[ºo°.]*\s*(\d{1,4})\s*\/\s*(\d{4})/iu', $edital, $e) ? sprintf('%02d/%s', (int) $e[1], $e[2]) : null,
            bancaNome: 'Fundação Sousândrade',
            urlEdital: $abertura,
            documents: $documents,
            links: [$this->baseUrl()],
            resumo: trim("{$concurso}. {$edital}"),
            confianca: 0.5,
            externalId: $item->externalId,
            rawHash: $rawHash,
            rawPath: $rawPath,
        );
    }

    /** "PREFEITURA MUNICIPAL DE BURITICUPU" → "Prefeitura Municipal de Buriticupu" (siglas curtas mantidas). */
    private static function titleCase(string $text): string
    {
        if (mb_strtoupper($text) !== $text) {
            return $text;
        }
        $words = explode(' ', mb_convert_case(mb_strtolower($text), MB_CASE_TITLE));
        foreach ($words as $i => $w) {
            if (in_array(mb_strtolower($w), ['de', 'da', 'do', 'das', 'dos', 'e', 'para', 'em'], true) && $i > 0) {
                $words[$i] = mb_strtolower($w);
            } elseif (preg_match('/^[A-ZÀ-Ú][a-zà-ú]{1,3}$/u', $w) && preg_match('/\b' . preg_quote(mb_strtoupper($w), '/') . '\b/u', $text) && in_array(mb_strtoupper($w), ['IFMA', 'UEMA', 'TAE', 'SEMED', 'SEMUS'], true)) {
                $words[$i] = mb_strtoupper($w);
            }
        }

        return implode(' ', $words);
    }
}
