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
use App\Domain\Normalization\PtDateParser;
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
    protected const string TITULO = '/edital.{0,60}abertura|abertura\s+(?:d[ae]s?\s+)?inscri|^concurso\s+p[úu]blico$|^processo\s+seletivo(?:\s+simplificado)?(?:$|\s+(?:para|de)\s)|^teste\s+seletivo$/iu';

    /** Entidade que abre o preâmbulo do edital ("A Universidade ... – UEMASUL, criada ..."). */
    private const string PREAMBULO = '/^(?:A|O)\s+((?:Universidade|Funda[çc][ãa]o|Instituto|Ag[êe]ncia|Empresa|Companhia|Hospital|Defensoria|Procuradoria|Junta|Controladoria)\s.{5,140}?)\s*(?:,|\s(?:torna|criad[ao]|com sede|inscrit[ao]|no uso)\b)/u';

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
        $pages = preg_split('/\f/u', $text) ?: [];
        $hit = self::lines((string) array_shift($pages));
        $lines = [...$prefix, ...$hit, ...self::lines(implode("\f", $pages))];
        $hitEnd = count($prefix) + count($hit);
        $titles = array_keys(array_filter($lines, self::isTitle(...)));
        // O título na página do trecho; sem ele, a página está no meio de um edital que começou
        // antes (o trecho achado é do corpo: "edital de abertura" no item 10), então vale o último
        // título das páginas anteriores; por fim, um que comece nas páginas seguintes.
        $inRange = static fn(int $from, int $to) => array_values(array_filter($titles, static fn(int $i) => $i >= $from && $i < $to));
        $start = $inRange(count($prefix), $hitEnd)[0]
            ?? array_last($inRange(0, count($prefix)))
            ?? $inRange($hitEnd, count($lines))[0]
            ?? null;
        if ($start === null) {
            throw new SkipItemException("Página do {$this->label()} sem abertura de concurso/seleção");
        }

        // As colunas se intercalam na ordem de leitura: o "EDITAL Nº ... DE ABERTURA" que completa o
        // título "CONCURSO PÚBLICO" pode vir até 3 linhas depois, ou logo acima
        // ("EDITAL Nº 118/2026 – PROGESA/UEMASUL" / "PROCESSO SELETIVO PARA CONTRATAÇÃO DE ...").
        $titulo = $lines[$start];
        if (preg_match('/edital/iu', $titulo) !== 1) {
            $above = $lines[$start - 1] ?? '';
            if (preg_match('/^edital\b/iu', $above) === 1 && mb_strlen($above) < 160 && preg_match('/\p{Ll}/u', $above) !== 1) {
                $titulo = $above . ' — ' . $titulo;
            } else {
                foreach (array_slice($lines, $start + 1, 3) as $next) {
                    if (preg_match('/^edital\b/iu', $next) === 1 && mb_strlen($next) < 160) {
                        $titulo .= ' — ' . $next;

                        break;
                    }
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

        // "A Universidade Estadual da Região Tocantina do Maranhão – UEMASUL, criada..." abrindo o
        // edital diz quem publica melhor que a secretaria do cabeçalho (ou que a falta dele).
        $orgao = self::orgaoDoPreambulo(implode(' ', array_slice($lines, $start + 1, 4)));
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
        $bodyLines = self::cronograma(array_slice($lines, $start));
        $news = $this->extractor->extract(GazetteText::blocks(implode("\n", $bodyLines)), $date);
        [$inscricaoInicio, $inscricaoFim] = $news->inscricaoFim !== null
            ? [$news->inscricaoInicio, $news->inscricaoFim]
            : self::periodoDoQuadro($bodyLines, $date);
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
            inscricaoInicio: $inscricaoInicio,
            inscricaoFim: $inscricaoFim,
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

    /**
     * Título de abertura: linha de cabeçalho, em maiúsculas. Uma frase do corpo que cita o "edital de
     * abertura" ("... a contar da data de publicação do edital de abertura") não é título, nem o
     * cabeçalho de um apêndice ("PROCESSO SELETIVO SIMPLIFICADO APÊNDICE B DO EDITAL ...").
     */
    private static function isTitle(string $line): bool
    {
        return mb_strlen($line) < 160
            && preg_match('/\p{Ll}/u', $line) !== 1
            && preg_match(self::TITULO, $line) === 1
            && preg_match('/\bAP[ÊE]NDICE\b|\bANEXO\b/u', $line) !== 1
            && ! GazetteText::isNotAbertura($line);
    }

    /**
     * Quadro de datas lido coluna a coluna: a célula da data vem numa linha sozinha antes do evento
     * ("17 a 29/11/2026" / "Período de inscrição, de forma online, por"). A data vai para o fim da
     * linha do evento, para o extrator achar as duas na mesma frase.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function cronograma(array $lines): array
    {
        $out = [];
        $pending = null;
        foreach ($lines as $line) {
            if (preg_match('/^\d{1,2}(?:\/\d{2}(?:\/\d{4})?)?(?:\s+(?:a|e|at[ée])\s+\d{1,2}(?:\/\d{2})?)?\/\d{2}\/\d{4}$/u', $line) === 1) {
                $pending = $line;

                continue;
            }
            $out[] = $pending !== null ? "{$line} {$pending}" : $line;
            $pending = null;
        }

        return $out;
    }

    /**
     * "Período de inscrição" do quadro de datas com as células intercaladas na ordem de leitura
     * ("Período de inscrição, de forma online, p o r" / "17 a" / "e-mail: ..." / "29/11/2026"): junta
     * os pedaços de data das linhas seguintes ("17 a" + "29/11/2026") e lê o primeiro período.
     *
     * @param  list<string>  $lines
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private static function periodoDoQuadro(array $lines, CarbonImmutable $ref): array
    {
        foreach ($lines as $i => $line) {
            if (preg_match('/^per[íi]odo\s+(?:de|das|para)\s+(?:as\s+)?inscri/iu', $line) !== 1) {
                continue;
            }
            preg_match_all('/\b\d{1,2}(?:\/\d{2}(?:\/\d{4})?)?\s+a\b|\b\d{1,2}\/\d{2}\/\d{4}\b/u', implode(' ', array_slice($lines, $i, 5)), $m);
            $ranges = PtDateParser::parseAllRanges(implode(' ', $m[0]), $ref);
            if ($ranges !== []) {
                return $ranges[0];
            }
        }

        return [null, null];
    }

    private static function orgaoDoPreambulo(string $text): ?string
    {
        return preg_match(self::PREAMBULO, $text, $m) === 1 ? trim((string) preg_replace('/\s+/u', ' ', $m[1])) : null;
    }

    /** @return list<string> */
    protected static function lines(string $text): array
    {
        $lines = array_map(static fn(string $l) => trim((string) preg_replace('/\s+/u', ' ', $l)), preg_split('/\R|\f/u', $text) ?: []);

        return array_values(array_filter($lines, static fn(string $l) => $l !== ''));
    }
}
