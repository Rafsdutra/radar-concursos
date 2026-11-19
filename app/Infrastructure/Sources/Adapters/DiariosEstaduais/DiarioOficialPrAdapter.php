<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\DiariosEstaduais;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use Carbon\CarbonImmutable;

/**
 * Diário Oficial do Paraná (DIOE, www.dioe.pr.gov.br), pela busca da plataforma nova.
 *
 * Busca: GET busca/busca/buscar/query/{página 0..}/di:AAAA-MM-DD/df:AAAA-MM-DD/?1=1&q="termo" →
 * resposta do Elasticsearch (10 por página) com diario_id, pagina, data e o texto da página — mas
 * com as colunas misturadas palavra a palavra. Por isso o texto vem do PDF da página
 * (portal/edicoes/download/{diario}/{pagina}, ~300 KB), lido na ordem das colunas.
 */
class DiarioOficialPrAdapter extends AbstractGazettePageAdapter
{
    private const int PAGE_SIZE = 10;

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $termos = array_map('strval', (array) ($this->config['termos'] ?? ['concurso público', 'teste seletivo', 'processo seletivo', 'abertura de inscrições']));
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $ini = $today->subDays((int) ($this->config['dias_retroativos'] ?? 2))->toDateString();
        $maxPages = (int) ($this->config['max_pages'] ?? 5);

        /** @var array<string, RawItem> $items */
        $items = [];
        foreach ($termos as $termo) {
            for ($page = 0; $page < $maxPages; $page++) {
                $data = $this->http->get(
                    $this->baseUrl() . "/busca/busca/buscar/query/{$page}/di:{$ini}/df:{$today->toDateString()}/?1=1",
                    ['q' => '"' . $termo . '"'],
                    conditional: false,
                )->json();
                $hits = (array) ($data['hits']['hits'] ?? []);
                foreach ($this->parseHits($hits) as $item) {
                    $items[$item->url] ??= $item;
                }
                if (count($hits) < self::PAGE_SIZE || ($page + 1) * self::PAGE_SIZE >= (int) ($data['hits']['total'] ?? 0)) {
                    break;
                }
            }
        }

        yield from array_values($items);
    }

    /**
     * @param  array<mixed>  $hits
     * @return list<RawItem>
     */
    public function parseHits(array $hits): array
    {
        $items = [];
        foreach ($hits as $hit) {
            $s = is_array($hit) ? (array) ($hit['_source'] ?? []) : [];
            if (! isset($s['diario_id'], $s['pagina'])) {
                continue;
            }
            [$diario, $pagina] = [(string) $s['diario_id'], (int) $s['pagina']];
            $items[] = new RawItem(
                url: $this->baseUrl() . "/portal/edicoes/download/{$diario}/{$pagina}",
                title: 'DIOE-PR ' . ($s['data'] ?? '') . " — p. {$pagina}",
                externalId: "dioe-pr:{$diario}:{$pagina}",
                uf: 'PR',
                meta: ['diario' => $diario, 'pagina' => $pagina, 'paginas' => (int) ($s['paginas'] ?? 0), 'data' => $s['data'] ?? null],
            );
        }

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $diario = (string) $item->meta['diario'];
        $pagina = (int) $item->meta['pagina'];
        $last = (int) ($item->meta['paginas'] ?? 0) ?: $pagina + 1;
        $text = implode("\f", array_map(fn(int $p) => $this->pageText($diario, $p), range($pagina, min($last, $pagina + 1))));
        $raw = $this->toConcurso($item, $text);
        if ($raw->orgaoNome !== $this->defaultOrgao() || $pagina <= 1) {
            return $raw;
        }

        // Órgão não está na página: o cabeçalho ficou no fim da anterior.
        return $this->toConcurso($item, $text, $this->pageText($diario, $pagina - 1));
    }

    private function pageText(string $diario, int $pagina): string
    {
        $pdf = $this->http->download($this->baseUrl() . "/portal/edicoes/download/{$diario}/{$pagina}", timeout: 120);
        if ($pdf === null || ! str_starts_with($pdf->body, '%PDF')) {
            return '';
        }

        return $this->reader->pdfPages($pdf->body, 1, 1);
    }

    protected function uf(): string
    {
        return 'PR';
    }

    protected function defaultOrgao(): string
    {
        return 'Governo do Estado do Paraná';
    }

    protected function label(): string
    {
        return 'DIOE-PR';
    }

    protected function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? $this->source->base_url ?? 'https://www.dioe.pr.gov.br'), '/');
    }
}
