<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters\DiariosEstaduais;

use App\Application\Collection\Contracts\SourceAdapter;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\DTO\SourceHealth;
use App\Application\Collection\Exceptions\SkipItemException;
use App\Domain\Concursos\TitleSignals;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\OrgaoClassifier;
use App\Infrastructure\Sources\Extraction\GazetteText;
use App\Infrastructure\Sources\Extraction\NewsTextExtractor;
use App\Infrastructure\Sources\Http\PoliteHttpClient;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Diário Oficial Eletrônico do RS (PROCERGS), pela API pública que o próprio site usa
 * (doe-backend.pro.rs.gov.br, endereço em diariooficial.rs.gov.br/environments/environment.json).
 *
 * Listagem: GET public/materias/?page=N&tipoDiario=DOE&queryString=concurso&dataIni&dataFim
 * (10 por página; a busca é por palavra, não por frase). Detalhe: GET public/materias/{id}, com
 * nomeEntidade (órgão), nomeTipoAssunto ("Edital de Abertura", "Retifica"...), conteudo (HTML) e
 * endereço do órgão. Só os tipos de matéria em que saem editais são abertos; entram as aberturas.
 */
class DiarioOficialRsAdapter implements SourceAdapter
{
    private const int PAGE_SIZE = 10;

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
        $termos = array_map('strval', (array) ($this->config['termos'] ?? ['concurso', 'processo seletivo']));
        $tipos = array_map('strval', (array) ($this->config['tipos_materia'] ?? ['Concursos', 'Editais', 'Recursos Humanos', 'Diversos', 'Comunicado', 'Súmulas']));
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $ini = $today->subDays((int) ($this->config['dias_retroativos'] ?? 2))->toDateString();
        $maxPages = (int) ($this->config['max_pages'] ?? 10);

        /** @var array<string, RawItem> $items */
        $items = [];
        foreach ($termos as $termo) {
            for ($page = 1; $page <= $maxPages; $page++) {
                $data = $this->http->get($this->apiUrl() . '/public/materias/', [
                    'page' => $page,
                    'tipoDiario' => 'DOE',
                    'queryString' => $termo,
                    'dataIni' => $ini,
                    'dataFim' => $today->toDateString(),
                ], conditional: false)->json();

                $collection = (array) ($data['collection'] ?? []);
                foreach ($this->parseListing($collection, $tipos) as $item) {
                    $items[$item->url] ??= $item;
                }
                if (count($collection) < self::PAGE_SIZE || $page * self::PAGE_SIZE >= (int) ($data['collectionSize'] ?? 0)) {
                    break;
                }
            }
        }

        yield from array_values($items);
    }

    /**
     * @param  array<mixed>  $collection
     * @param  list<string>  $tipos  tipos de matéria em que saem editais
     * @return list<RawItem>
     */
    public function parseListing(array $collection, array $tipos): array
    {
        $items = [];
        foreach ($collection as $m) {
            if (! is_array($m) || ! isset($m['id']) || ! in_array((string) ($m['tipoMateria'] ?? ''), $tipos, true)) {
                continue;
            }
            $id = (string) $m['id'];
            $items[] = new RawItem(
                url: $this->siteUrl() . '/materia?id=' . $id,
                title: 'DOE-RS ' . ($m['data'] ?? '') . ' — ' . ($m['tipoMateria'] ?? ''),
                externalId: 'doe-rs:' . $id,
                uf: 'RS',
                meta: ['id' => $id, 'data' => $m['data'] ?? null, 'tipo_materia' => $m['tipoMateria'] ?? null],
            );
        }

        return $items;
    }

    public function fetchDetail(RawItem $item): RawConcurso
    {
        $m = $this->http->get($this->apiUrl() . '/public/materias/' . $item->meta['id'], conditional: false)->json();

        return $this->toConcurso($item, $m);
    }

    /** @param  array<mixed>  $m  matéria (public/materias/{id}) */
    public function toConcurso(RawItem $item, array $m): RawConcurso
    {
        $texto = GazetteText::plain((string) ($m['conteudo'] ?? ''));
        $orgao = GazetteText::titleCase((string) ($m['nomeEntidade'] ?? ''));
        if ($texto === '' || $orgao === '') {
            throw new SkipItemException('Matéria do DOE-RS sem texto ou órgão');
        }
        $titulo = strtok($texto, "\n") ?: '';
        $assunto = (string) ($m['nomeTipoAssunto'] ?? '');
        $abertura = $assunto !== ''
            ? preg_match('/abertura/iu', $assunto) === 1 && preg_match('/reabertura|retifica/iu', $titulo) !== 1
            : GazetteText::isAbertura($titulo, $texto);
        if (! $abertura) {
            throw new SkipItemException('Matéria do DOE-RS que não é abertura de concurso/seleção');
        }

        $date = $this->date((string) ($m['dataPublicacao'] ?? '')) ?? CarbonImmutable::instance($this->clock->now())->startOfDay();
        $news = $this->extractor->extract(GazetteText::blocks($texto), $date);
        $tipo = TitleSignals::tipo($titulo . ' ' . mb_substr($texto, 0, 3000));
        $esfera = OrgaoClassifier::esfera($orgao) ?? Esfera::Estadual;

        return new RawConcurso(
            url: $item->url,
            titulo: ($tipo === TitleSignals::TIPO_SELETIVO ? 'Processo seletivo' : 'Concurso público') . " — {$orgao}",
            orgaoNome: $orgao,
            uf: 'RS',
            municipioNome: $esfera === Esfera::Municipal ? OrgaoClassifier::municipioFromNome($orgao) : null,
            esfera: $esfera,
            statusHint: ConcursoStatus::EditalPublicado,
            tipo: $tipo,
            numeroEdital: GazetteText::numeroEdital($titulo, $date->year) ?? $news->numeroEdital,
            ano: $date->year,
            inscricaoInicio: $news->inscricaoInicio,
            inscricaoFim: $news->inscricaoFim,
            dataProva: $news->dataProva,
            taxaMin: $news->taxaMin,
            taxaMax: $news->taxaMax,
            salarioFaixa: $news->salarioFaixa,
            escolaridades: $news->escolaridades,
            cargos: $news->cargos,
            resumo: $titulo !== '' ? $titulo : null,
            texto: $news->text,
            publishedAt: $date,
            confianca: 0.6,
            externalId: $item->externalId,
        );
    }

    public function health(): SourceHealth
    {
        $start = microtime(true);
        try {
            $this->http->get($this->apiUrl() . '/public/materias/feed', conditional: false);
        } catch (Throwable $e) {
            return SourceHealth::fail($e->getMessage());
        }

        return SourceHealth::ok(latencyMs: (int) ((microtime(true) - $start) * 1000));
    }

    /** "09-11-2026" ou "09/11/2026". */
    private function date(string $value): ?CarbonImmutable
    {
        return preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $value, $d) === 1
            ? CarbonImmutable::create((int) $d[3], (int) $d[2], (int) $d[1])?->startOfDay()
            : null;
    }

    private function apiUrl(): string
    {
        return rtrim((string) ($this->config['api_url'] ?? 'https://doe-backend.pro.rs.gov.br'), '/');
    }

    private function siteUrl(): string
    {
        return rtrim((string) ($this->source->base_url ?? 'https://www.diariooficial.rs.gov.br'), '/');
    }
}
