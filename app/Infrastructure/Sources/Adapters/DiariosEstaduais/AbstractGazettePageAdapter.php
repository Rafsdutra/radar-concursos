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
use App\Infrastructure\Documents\DocumentTextReader;
use App\Infrastructure\Sources\Extraction\GazetteText;
use App\Infrastructure\Sources\Extraction\NewsTextExtractor;
use App\Infrastructure\Sources\Http\PoliteHttpClient;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Diário estadual em que a busca aponta uma página (do PDF) e o texto vem dela: o título da
 * abertura ("EDITAL Nº 01/2026 DE ABERTURA DE INSCRIÇÕES") marca a matéria e o órgão é a linha
 * de órgão logo acima dele (na mesma página ou no fim da anterior).
 */
abstract class AbstractGazettePageAdapter implements SourceAdapter
{
    protected const string TITULO = '/edital.{0,60}abertura|abertura\s+(?:das?\s+)?inscri|^concurso\s+p[úu]blico$|^processo\s+seletivo(?:\s+simplificado)?$|^teste\s+seletivo$/iu';

    private const string ORGAO = '/^(SECRETARIA|POL[IÍ]CIA|CORPO DE BOMBEIROS|FUNDA[ÇC][ÃA]O|INSTITUTO|UNIVERSIDADE|AG[ÊE]NCIA|DEPARTAMENTO|COMPANHIA|EMPRESA|DEFENSORIA|PROCURADORIA|TRIBUNAL|ASSEMBLEIA|CONSELHO|HOSPITAL|CASA CIVIL|CASA MILITAR|ESCOLA|CENTRO|GABINETE|CONTROLADORIA|JUNTA|DETRAN|PARAN[ÁA]PREVID[ÊE]NCIA|SANEPAR|COPEL|AGERP|IMESC|UEMA|UEMASUL|UEL|UEM|UEPG|UNIOESTE|UNICENTRO|UENP|UNESPAR)\b[^a-z]{0,120}$/u';

    /** Começo de outra publicação logo abaixo do órgão (não é continuação do nome). */
    private const string OUTRA_PUBLICACAO = '/^(?:PORTARIA|EDITAL|AVISO|EXTRATO|RESOLU|DECRETO|TERMO|ATO\b|LEI\b|CONTRATO|PROCESSO|CONCURSO|RESULTADO|ANEXO|ERRATA|COMUNICADO|DESPACHO|INSTRU)/u';

    /** @param  array<string, mixed>  $config */
    public function __construct(
        protected readonly Source $source,
        protected readonly PoliteHttpClient $http,
        protected readonly NewsTextExtractor $extractor,
        protected readonly DocumentTextReader $reader,
        protected readonly ClockInterface $clock,
        protected readonly array $config = [],
    ) {}

    abstract protected function uf(): string;

    /** Órgão quando a página não mostra um ("Governo do Estado do ..."). */
    abstract protected function defaultOrgao(): string;

    /** Nome curto para as mensagens ("DOE-MA"). */
    abstract protected function label(): string;

    abstract protected function baseUrl(): string;

    /**
     * @param  string  $text  texto da página do trecho e das seguintes (pdftotext, ordem de leitura)
     * @param  string  $before  texto da página anterior (só para achar o órgão)
     */
    public function toConcurso(RawItem $item, string $text, string $before = ''): RawConcurso
    {
        $prefix = self::lines($before);
        $lines = [...$prefix, ...self::lines($text)];
        $start = null;
        foreach ($lines as $i => $line) {
            if ($i >= count($prefix) && mb_strlen($line) < 160 && preg_match(self::TITULO, $line) === 1 && ! GazetteText::isNotAbertura($line)) {
                $start = $i;

                break;
            }
        }
        if ($start === null) {
            throw new SkipItemException("Página do {$this->label()} sem abertura de concurso/seleção");
        }

        // As colunas se intercalam na ordem de leitura: o "EDITAL Nº ... DE ABERTURA" que completa o
        // título "CONCURSO PÚBLICO" pode vir até 3 linhas depois.
        $titulo = $lines[$start];
        if (preg_match('/edital/iu', $titulo) !== 1) {
            foreach (array_slice($lines, $start + 1, 3) as $next) {
                if (preg_match('/^edital\b/iu', $next) === 1 && mb_strlen($next) < 160) {
                    $titulo .= ' — ' . $next;

                    break;
                }
            }
        }
        // O que vem logo abaixo do título faz parte dele ("EDITAL 136/2026" / "RESULTADO FINAL").
        $header = $titulo;
        foreach (array_slice($lines, $start + 1, 3) as $next) {
            if (preg_match('/\p{Ll}/u', $next) !== 1) {
                $header .= ' ' . $next;
            }
        }
        if (GazetteText::isNotAbertura($header)) {
            throw new SkipItemException("Página do {$this->label()} com publicação que não é abertura: {$header}");
        }

        $orgao = null;
        for ($i = $start - 1; $i >= max(0, $start - 25) && $orgao === null; $i--) {
            if (preg_match(self::ORGAO, $lines[$i]) === 1) {
                $orgao = GazetteText::titleCase($this->orgaoComContinuacao($lines, $i, $start));
            }
        }
        $orgao ??= $this->defaultOrgao();
        $body = implode("\n", array_slice($lines, $start));
        if (! GazetteText::isAbertura($titulo, $body)) {
            throw new SkipItemException("Página do {$this->label()} sem abertura de concurso/seleção");
        }

        $date = isset($item->meta['data']) ? CarbonImmutable::parse((string) $item->meta['data']) : CarbonImmutable::instance($this->clock->now())->startOfDay();
        $news = $this->extractor->extract(GazetteText::blocks($body), $date);
        $tipo = TitleSignals::tipo($titulo . ' ' . mb_substr($body, 0, 3000));
        $esfera = OrgaoClassifier::esfera($orgao) ?? Esfera::Estadual;

        return new RawConcurso(
            url: $item->url,
            titulo: ($tipo === TitleSignals::TIPO_SELETIVO ? 'Processo seletivo' : 'Concurso público') . " — {$orgao}",
            orgaoNome: $orgao,
            uf: $this->uf(),
            municipioNome: $esfera === Esfera::Municipal ? OrgaoClassifier::municipioFromNome($orgao) : null,
            esfera: $esfera,
            statusHint: ConcursoStatus::EditalPublicado,
            tipo: $tipo,
            // O número do título vale mais que um número citado no corpo (outro edital, uma lei...).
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
            resumo: $titulo,
            texto: $news->text,
            publishedAt: $date,
            confianca: 0.5,
            externalId: $item->externalId,
        );
    }

    public function health(): SourceHealth
    {
        $start = microtime(true);
        try {
            $this->http->get($this->baseUrl() . '/', conditional: false);
        } catch (Throwable $e) {
            return SourceHealth::fail($e->getMessage());
        }

        return SourceHealth::ok(latencyMs: (int) ((microtime(true) - $start) * 1000));
    }

    /**
     * Nome de órgão quebrado em linhas ("SECRETARIA DE ESTADO DE ADMINISTRAÇÃO" / "PENITENCIÁRIA"):
     * junta as linhas seguintes em maiúsculas, sem números, que não começam outra publicação.
     *
     * @param  list<string>  $lines
     */
    private function orgaoComContinuacao(array $lines, int $i, int $limit): string
    {
        $orgao = $lines[$i];
        for ($j = $i + 1; $j < min($limit, $i + 3); $j++) {
            $next = $lines[$j];
            if (mb_strlen($next) > 60 || preg_match('/[\p{Ll}\d]/u', $next) === 1
                || preg_match(self::TITULO, $next) === 1 || preg_match(self::ORGAO, $next) === 1
                || preg_match(self::OUTRA_PUBLICACAO, $next) === 1) {
                break;
            }
            $orgao .= ' ' . $next;
        }

        return $orgao;
    }

    /** @return list<string> */
    protected static function lines(string $text): array
    {
        $lines = array_map(static fn(string $l) => trim((string) preg_replace('/\s+/u', ' ', $l)), preg_split('/\R|\f/u', $text) ?: []);

        return array_values(array_filter($lines, static fn(string $l) => $l !== ''));
    }
}
