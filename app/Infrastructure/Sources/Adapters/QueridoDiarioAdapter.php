<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters;

use App\Application\Collection\Contracts\ReportsCoverage;
use App\Application\Collection\Contracts\SourceAdapter;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawDocument;
use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\DTO\SourceHealth;
use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DocumentType;
use App\Domain\Enums\Esfera;
use App\Infrastructure\Sources\Extraction\NewsTextExtractor;
use App\Infrastructure\Sources\Http\PoliteHttpClient;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Querido Diário (Open Knowledge Brasil) — diários oficiais municipais.
 *
 * API v1: GET /gazettes?querystring=...&published_since=...&size=...&offset=...
 * Resposta: {total_gazettes, gazettes: [{territory_id, territory_name, state_code, date,
 * url, txt_url, edition, is_extra_edition, excerpts: [...]}]}.
 *
 * A cobertura é parcial (só os municípios com raspador): os territórios vistos em cada
 * coleta ficam registrados em sources.config.cobertura. Só trechos que indicam abertura
 * de concurso/seleção viram registro; convocações, homologações etc. são ignorados.
 * Os registros entram com confiança baixa e vão para a fila de revisão.
 */
class QueridoDiarioAdapter implements ReportsCoverage, SourceAdapter
{
    private const string ABERTURA = '/edital\s+(?:n[º°o.]*\s*[\d\/]+\s*)?(?:de\s+)?abertura|abertura\s+(?:das?\s+)?inscri|torna\s+p[úu]blic\w*\s+(?:a\s+)?(?:realiza|abertura)|inscri[çc][õo]es\s+(?:estar[ãa]o\s+)?abertas|inscri[çc][õo]es\s+(?:no\s+per[íi]odo|de\s+\d)|realiza[çc][ãa]o\s+de\s+concurso\s+p[úu]blico/iu';

    /** @var array<string, array<string, true>> */
    private array $coverage = [];

    /** @param  array<string, mixed>  $config */
    public function __construct(
        protected readonly Source $source,
        protected readonly PoliteHttpClient $http,
        protected readonly NewsTextExtractor $extractor,
        protected readonly ClockInterface $clock,
        protected readonly array $config = [],
    ) {}

    /** @return iterable<RawItem> */
    public function fetchListing(): iterable
    {
        $ufs = array_map('mb_strtoupper', (array) ($this->config['ufs'] ?? ['PR', 'SC', 'RS', 'MA']));
        $termos = (array) ($this->config['termos'] ?? ['concurso público']);
        $since = CarbonImmutable::instance($this->clock->now())->startOfDay()->subDays((int) ($this->config['dias_retroativos'] ?? 3))->toDateString();
        $pageSize = (int) ($this->config['page_size'] ?? 100);
        $maxPages = (int) ($this->config['max_pages'] ?? 20);

        /** @var array<string, RawItem> $items */
        $items = [];
        foreach ($termos as $termo) {
            for ($page = 0; $page < $maxPages; $page++) {
                $data = $this->http->get($this->baseUrl() . '/gazettes', [
                    'querystring' => '"' . $termo . '"',
                    'published_since' => $since,
                    'excerpt_size' => 600,
                    'number_of_excerpts' => 3,
                    'size' => $pageSize,
                    'offset' => $page * $pageSize,
                    'sort_by' => 'descending_date',
                ], conditional: false)->json();

                $gazettes = (array) ($data['gazettes'] ?? []);
                foreach ($this->parseGazettes($gazettes, $ufs) as $item) {
                    $existing = $items[$item->url] ?? null;
                    $items[$item->url] = $existing === null ? $item : new RawItem(
                        url: $existing->url,
                        title: $existing->title,
                        externalId: $existing->externalId,
                        uf: $existing->uf,
                        meta: [...$existing->meta, 'excerpts' => array_values(array_unique([
                            ...(array) $existing->meta['excerpts'], ...(array) $item->meta['excerpts'],
                        ]))],
                    );
                }

                if (count($gazettes) < $pageSize) {
                    break;
                }
            }
        }

        yield from array_values($items);
    }

    /**
     * @param  array<mixed>  $gazettes
     * @param  list<string>  $ufs
     * @return list<RawItem>
     */
    public function parseGazettes(array $gazettes, array $ufs): array
    {
        $items = [];
        foreach ($gazettes as $g) {
            if (! is_array($g)) {
                continue;
            }
            $uf = mb_strtoupper((string) ($g['state_code'] ?? ''));
            if (! in_array($uf, $ufs, true)) {
                continue;
            }
            $territoryId = (string) ($g['territory_id'] ?? '');
            $this->coverage[$uf][$territoryId] = true;

            $url = (string) ($g['url'] ?? $g['txt_url'] ?? '');
            if ($url === '') {
                continue;
            }
            $date = (string) ($g['date'] ?? '');
            $name = (string) ($g['territory_name'] ?? '');

            $items[] = new RawItem(
                url: $url,
                title: "Diário Oficial de {$name}/{$uf} — {$date}",
                externalId: $territoryId . ':' . $date . ':' . ($g['edition'] ?? ''),
                uf: $uf,
                meta: [
                    'territory_id' => $territoryId,
                    'territory_name' => $name,
                    'date' => $date,
                    'txt_url' => $g['txt_url'] ?? null,
                    'excerpts' => array_values(array_map('strval', (array) ($g['excerpts'] ?? []))),
                ],
            );
        }

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $excerpts = array_values(array_filter(
            (array) ($item->meta['excerpts'] ?? []),
            fn($e) => is_string($e) && preg_match(self::ABERTURA, $e),
        ));
        if ($excerpts === []) {
            throw new SkipItemException('Diário sem indicação de abertura de concurso/seleção');
        }

        $date = isset($item->meta['date']) ? CarbonImmutable::parse((string) $item->meta['date']) : CarbonImmutable::instance($this->clock->now())->startOfDay();
        $news = $this->extractor->extract(array_map(static fn(string $e) => ['type' => 'p', 'text' => $e], $excerpts), $date);
        $municipio = (string) ($item->meta['territory_name'] ?? '');
        $joined = implode(' ', $excerpts);
        $tipo = TitleSignals::tipo($joined);

        return new RawConcurso(
            url: $item->url,
            titulo: ($tipo === TitleSignals::TIPO_SELETIVO ? 'Processo seletivo' : 'Concurso público') . " — {$municipio}/{$item->uf}",
            orgaoNome: "Prefeitura de {$municipio}",
            uf: $item->uf,
            municipioNome: $municipio,
            esfera: Esfera::Municipal,
            statusHint: ConcursoStatus::EditalPublicado,
            tipo: $tipo,
            numeroEdital: $news->numeroEdital,
            ano: $date->year,
            inscricaoInicio: $news->inscricaoInicio,
            inscricaoFim: $news->inscricaoFim,
            dataProva: $news->dataProva,
            taxaMin: $news->taxaMin,
            taxaMax: $news->taxaMax,
            salarioFaixa: $news->salarioFaixa,
            escolaridades: $news->escolaridades,
            cargos: $news->cargos,
            documents: [new RawDocument($item->url, DocumentType::Outro, $item->title)],
            texto: $news->text,
            publishedAt: $date,
            confianca: 0.4,
            externalId: $item->externalId,
        );
    }

    public function health(): SourceHealth
    {
        $start = microtime(true);
        try {
            $this->http->get($this->baseUrl() . '/gazettes', ['size' => 1], conditional: false);
        } catch (Throwable $e) {
            return SourceHealth::fail($e->getMessage());
        }

        return SourceHealth::ok(latencyMs: (int) ((microtime(true) - $start) * 1000));
    }

    /** @return array<string, list<string>> */
    public function coverage(): array
    {
        return array_map(static fn(array $ids) => array_map('strval', array_keys($ids)), $this->coverage);
    }

    private function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? $this->source->base_url), '/');
    }
}
