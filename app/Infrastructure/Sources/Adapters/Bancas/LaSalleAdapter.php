<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\Bancas;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Domain\Normalization\TextNormalizer;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Fundação La Salle (fundacaolasalle.org.br) — banca do RS.
 *
 * Listagem: API REST do WordPress (tipo "concurso"): título ("Município de Ivoti/RS"), link e
 * data de modificação. Só entram concursos modificados nos últimos N dias (max_age_days).
 * Detalhe: a página do concurso lista as publicações (li.item.document → PDF, título e data).
 *
 * robots.txt (verificado em 11/2026) só proíbe /wp-admin/.
 */
class LaSalleAdapter extends AbstractBancaAdapter
{
    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $result = $this->fetchListingPage($this->baseUrl() . '/wp-json/wp/v2/concurso?per_page=50&_fields=id,link,title,modified');
        if ($result === null) {
            return [];
        }

        return $this->parseListing($result->json());
    }

    /**
     * @param  array<mixed>  $json
     * @return list<RawItem>
     */
    public function parseListing(array $json): array
    {
        $cutoff = $this->today()->subDays((int) ($this->config['max_age_days'] ?? 150));
        $defaultUf = isset($this->config['default_uf']) ? (string) $this->config['default_uf'] : null;
        $items = [];
        foreach ($json as $row) {
            if (! is_array($row) || ! isset($row['link'], $row['title']['rendered'])) {
                continue;
            }
            $modified = CarbonImmutable::parse((string) ($row['modified'] ?? 'now'));
            if ($modified->lt($cutoff)) {
                continue;
            }
            $title = html_entity_decode(strip_tags((string) $row['title']['rendered']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $parsed = self::parseTitle($title, $defaultUf);
            if ($parsed['uf'] !== null && ! in_array($parsed['uf'], $this->ufs(), true)) {
                continue;
            }
            $items[] = new RawItem(
                url: (string) $row['link'],
                title: $title,
                externalId: isset($row['id']) ? (string) $row['id'] : null,
                uf: $parsed['uf'],
                meta: ['modified' => (string) ($row['modified'] ?? '')],
            );
        }

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $result = $this->http->get($item->url);

        return $this->parseDetail($this->crawler($result), $item, $result->hash, $result->path);
    }

    public function parseDetail(Crawler $page, RawItem $item, ?string $rawHash = null, ?string $rawPath = null): RawConcurso
    {
        $parsed = self::parseTitle($item->title, isset($this->config['default_uf']) ? (string) $this->config['default_uf'] : null);

        $links = $page->filter('li.item.document a.link-item[href]')->each(fn(Crawler $a) => [
            'url' => (string) $a->link()->getUri(),
            'title' => trim((string) ($this->text($a, 'h4.label') ?? $a->text('', true))),
        ]);
        $links = array_values(array_filter($links, static fn(array $l) => (bool) preg_match('/\.pdf(\?|$)/i', $l['url'])));
        [$documents, $edital] = $this->documents($links);
        $numero = null;
        foreach ($links as $l) {
            if (preg_match('/abertura\s*n[º°o.]*\s*(\d{1,4})\s*\/\s*(\d{4})/iu', $l['title'], $m)) {
                $numero = sprintf('%02d/%s', (int) $m[1], $m[2]);
            }
        }

        return new RawConcurso(
            url: $item->url,
            titulo: "Concurso {$parsed['orgao']} (Fundação La Salle)",
            orgaoNome: $parsed['orgao'],
            uf: $parsed['uf'],
            municipioNome: $parsed['municipio'],
            numeroEdital: $numero,
            bancaNome: 'Fundação La Salle',
            urlEdital: $edital,
            documents: $documents,
            links: [$this->baseUrl()],
            confianca: 0.5,
            externalId: $item->externalId,
            rawHash: $rawHash,
            rawPath: $rawPath,
        );
    }

    /**
     * "Município de Ivoti/RS", "Fundação Hospital Centenário – São Leopoldo", "Município de Porto Alegre"
     *
     * @return array{orgao: string, municipio: string|null, uf: string|null}
     */
    public static function parseTitle(string $title, ?string $defaultUf = null): array
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        $uf = $defaultUf;
        if (preg_match('/\s*\/\s*([A-Z]{2})$/u', $title, $m)) {
            $uf = $m[1];
            $title = trim(substr($title, 0, -strlen($m[0])));
        }
        $municipio = null;
        if (preg_match('/^munic[íi]pio de (.+)$/iu', $title, $m)) {
            $municipio = $m[1];
        } elseif (preg_match('/\s[–-]\s(.+)$/u', $title, $m)) {
            $municipio = $m[1];
        }
        $orgao = $title;
        if ($municipio !== null && TextNormalizer::normalize($orgao) === TextNormalizer::normalize("municipio de {$municipio}")) {
            $orgao = "Prefeitura Municipal de {$municipio}";
        }

        return ['orgao' => $orgao, 'municipio' => $municipio, 'uf' => $uf];
    }
}
