<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\DiariosEstaduais;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\Exceptions\SourceException;
use App\Infrastructure\Documents\DocumentTextReader;
use App\Infrastructure\Sources\Extraction\GazetteText;
use App\Infrastructure\Sources\Extraction\NewsTextExtractor;
use App\Infrastructure\Sources\Http\PoliteHttpClient;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Psr\Clock\ClockInterface;

/**
 * Diário Oficial de Santa Catarina (portal.doe.sea.sc.gov.br). Não há busca por texto pública:
 * a lista de edições (GET apis/jornal/?page=1&perPage=20&dtStart&dtEnd, com dsArquivo) é pública e
 * cada edição é um PDF (~6 MB). O PDF de cada edição é baixado uma vez (marcado no cache), o texto
 * é lido página a página e as páginas com título de abertura viram itens, com o texto nelas.
 */
class DiarioOficialScAdapter extends AbstractGazettePageAdapter
{
    /** @param  array<string, mixed>  $config */
    public function __construct(
        Source $source,
        PoliteHttpClient $http,
        NewsTextExtractor $extractor,
        DocumentTextReader $reader,
        ClockInterface $clock,
        protected readonly Cache $cache,
        array $config = [],
    ) {
        parent::__construct($source, $http, $extractor, $reader, $clock, $config);
    }

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $ini = $today->subDays((int) ($this->config['dias_retroativos'] ?? 1));
        $data = $this->http->get($this->baseUrl() . '/apis/jornal/', [
            'page' => 1,
            'perPage' => 20,
            'dtStart' => $ini->toDateString() . ' 00:00:00',
            'dtEnd' => $today->toDateString() . ' 23:59:59',
        ], conditional: false)->json();
        if (($data['error'] ?? false) === true) {
            throw new SourceException('Lista de edições do DOE-SC respondeu com erro');
        }

        foreach ((array) ($data['records']['data'] ?? []) as $jornal) {
            if (! is_array($jornal) || ($jornal['stCancelado'] ?? false) || ! ($jornal['stAprovado'] ?? false) || empty($jornal['dsArquivo'])) {
                continue;
            }
            $doneKey = 'doe-sc:jornal:' . $jornal['cdJornal'];
            if ($this->cache->has($doneKey)) {
                continue;
            }
            $pdf = $this->http->download($this->baseUrl() . '/repositorio' . $jornal['dsArquivo'], timeout: 300);
            if ($pdf === null) {
                continue;
            }
            if (! str_starts_with($pdf->body, '%PDF')) {
                throw new SourceException("PDF da edição {$jornal['vlNumero']} do DOE-SC inválido");
            }
            yield from $this->pagesWithAbertura($jornal, $this->reader->pdfPages($pdf->body, 1, 2000));
            $this->cache->put($doneKey, true, 10 * 86400);
        }
    }

    /**
     * Páginas da edição com título de abertura (o texto vai no item; o detalhe não faz requisição).
     *
     * @param  array<mixed>  $jornal  edição (apis/jornal)
     * @return list<RawItem>
     */
    public function pagesWithAbertura(array $jornal, string $text): array
    {
        $pages = explode("\f", $text);
        $date = substr((string) ($jornal['dtPublicacao'] ?? ''), 0, 10);
        $items = [];
        foreach ($pages as $i => $page) {
            if (! $this->hasTitulo($page)) {
                continue;
            }
            $numero = (string) ($jornal['vlNumero'] ?? $jornal['cdJornal']);
            $items[] = new RawItem(
                url: $this->baseUrl() . '/repositorio' . $jornal['dsArquivo'] . '#page=' . ($i + 1),
                title: "DOE-SC {$numero} — p. " . ($i + 1),
                externalId: "doe-sc:{$numero}:" . ($i + 1),
                uf: 'SC',
                meta: [
                    'data' => $date !== '' ? $date : null,
                    'texto' => $page . "\f" . ($pages[$i + 1] ?? ''),
                    'antes' => $pages[$i - 1] ?? '',
                ],
            );
        }

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        return $this->toConcurso($item, (string) ($item->meta['texto'] ?? ''), (string) ($item->meta['antes'] ?? ''));
    }

    private function hasTitulo(string $page): bool
    {
        foreach (self::lines($page) as $line) {
            if (mb_strlen($line) < 160 && preg_match(self::TITULO, $line) === 1
                && ! GazetteText::isNotAbertura($line)) {
                return true;
            }
        }

        return false;
    }

    protected function uf(): string
    {
        return 'SC';
    }

    protected function defaultOrgao(): string
    {
        return 'Governo do Estado de Santa Catarina';
    }

    protected function label(): string
    {
        return 'DOE-SC';
    }

    protected function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? $this->source->base_url ?? 'https://portal.doe.sea.sc.gov.br'), '/');
    }
}
