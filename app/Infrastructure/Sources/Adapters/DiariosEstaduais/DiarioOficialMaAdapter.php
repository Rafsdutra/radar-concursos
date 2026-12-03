<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\DiariosEstaduais;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\Exceptions\SourceException;
use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Diário Oficial do Maranhão (diariooficial.ma.gov.br), pela busca do próprio site.
 *
 * Busca: GET ajax.busca.php?termo=...&datai=AAAA-MM-DD&dataf=AAAA-MM-DD → JSON com `es_html`, um card
 * por trecho encontrado (caderno, "Publicado em", trecho, página e o código da edição, ex.
 * EX20261118, no onClick do botão). O texto completo só existe no PDF da edição
 * (download.php?arq=EX20261118, ~3 MB): ele é baixado uma vez por coleta e só as páginas com trecho
 * são lidas.
 */
class DiarioOficialMaAdapter extends AbstractGazettePageAdapter
{
    /** @var array<string, string> PDF de cada edição, baixado uma vez por coleta */
    private array $pdfs = [];

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $termos = array_map('strval', (array) ($this->config['termos'] ?? ['abertura de inscrições', 'concurso público', 'processo seletivo simplificado']));
        $cadernos = array_map('mb_strtoupper', array_map('strval', (array) ($this->config['cadernos'] ?? ['EXECUTIVO'])));
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $ini = $today->subDays((int) ($this->config['dias_retroativos'] ?? 2))->toDateString();

        /** @var array<string, RawItem> $items */
        $items = [];
        foreach ($termos as $termo) {
            $data = $this->http->get($this->baseUrl() . '/ajax.busca.php', [
                'termo' => $termo,
                'datai' => $ini,
                'dataf' => $today->toDateString(),
            ], conditional: false)->json();
            $busca = (array) ($data['busca'] ?? []);
            if (($busca['erro'] ?? false) === true) {
                throw new SourceException('Busca do DOE-MA respondeu com erro: ' . (string) ($busca['msn'] ?? ''));
            }

            foreach ($this->parseCards((string) ($busca['es_html'] ?? ''), $cadernos) as $item) {
                $items[$item->url] ??= $item;
            }
        }

        yield from array_values($items);
    }

    /**
     * Um item por página de edição com trecho encontrado.
     *
     * @param  list<string>  $cadernos
     * @return list<RawItem>
     */
    public function parseCards(string $html, array $cadernos): array
    {
        if (trim($html) === '') {
            return [];
        }
        /** @var array<string, RawItem> $items */
        $items = [];
        (new Crawler('<div>' . $html . '</div>'))->filter('.card-body')->each(function (Crawler $card) use (&$items, $cadernos): void {
            $caderno = mb_strtoupper(trim($card->filter('strong')->first()->text('')));
            $onclick = (string) $card->filter('a.btnVermais')->attr('onclick');
            if (! in_array($caderno, $cadernos, true)
                || preg_match("/setModal\\('[^']*','[^']*','([A-Z]{2}\\d{8})','[^']*','(\\d+)'/", $onclick, $m) !== 1) {
                return;
            }
            [$edicao, $pagina] = [$m[1], (int) $m[2]];
            preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $card->filter('#dataPub, .text-muted')->first()->text(''), $d);

            $url = $this->baseUrl() . '/download.php?arq=' . $edicao . '#page=' . $pagina;
            $items[$url] ??= new RawItem(
                url: $url,
                title: "DOE-MA {$caderno} " . ($d[0] ?? $edicao) . " — p. {$pagina}",
                externalId: "doe-ma:{$edicao}:{$pagina}",
                uf: 'MA',
                meta: ['edicao' => $edicao, 'pagina' => $pagina, 'data' => isset($d[3]) ? "{$d[3]}-{$d[2]}-{$d[1]}" : null],
            );
        });

        return array_values($items);
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $edicao = (string) $item->meta['edicao'];
        $pagina = (int) $item->meta['pagina'];
        $this->pdfs[$edicao] ??= $this->downloadPdf($edicao);
        // A página do trecho e as duas seguintes (o edital continua nelas). As anteriores dão o órgão e,
        // quando o trecho cai no meio de um edital longo (UEMASUL: começa 4 páginas antes), o título.
        $first = max(1, $pagina - (int) ($this->config['paginas_anteriores'] ?? 8));
        $pages = explode("\f", $this->reader->pdfPages($this->pdfs[$edicao], $first, $pagina + 2));
        $before = implode("\f", array_splice($pages, 0, $pagina - $first));

        return $this->toConcurso($item, implode("\f", $pages), $before);
    }

    private function downloadPdf(string $edicao): string
    {
        $result = $this->http->download($this->baseUrl() . '/download.php?arq=' . $edicao, timeout: 180);
        if ($result === null || ! str_starts_with($result->body, '%PDF')) {
            throw new SourceException("PDF da edição {$edicao} do DOE-MA indisponível");
        }

        return $result->body;
    }

    protected function uf(): string
    {
        return 'MA';
    }

    protected function defaultOrgao(): string
    {
        return 'Governo do Estado do Maranhão';
    }

    protected function label(): string
    {
        return 'DOE-MA';
    }

    protected function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? $this->source->base_url ?? 'https://www.diariooficial.ma.gov.br'), '/');
    }
}
