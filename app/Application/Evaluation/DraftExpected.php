<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Contracts\EditalParser;
use App\Application\Contracts\EvaluationDataset;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Normalization\TextNormalizer;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Caso de uso: rascunho do gabarito para conferência humana (`esperado.rascunho.json`).
 *
 * Junta regras e IA. Onde concordam, o valor entra; onde só uma leu, entra marcado com a origem;
 * onde divergem, fica nulo e as duas versões vão em `_conferir`. O rascunho não é gabarito: só
 * vira `esperado.json` depois de conferido no edital — senão a avaliação mediria a concordância
 * entre as leituras, não o acerto.
 */
final readonly class DraftExpected
{
    public function __construct(
        private EvaluationDataset $dataset,
        private EditalParser $parser,
        private ClockInterface $clock,
    ) {}

    /** @return array<string, array{path: string, cargos: int, conferir: int}> */
    public function __invoke(?string $only = null): array
    {
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $written = [];
        foreach ($this->dataset->cases($only) as $case) {
            $rules = Reading::fromRules($this->parser->parse($case->text, $today));
            $llm = $case->llmPayload !== null ? Reading::fromLlm($case->llmPayload) : new Reading([]);
            [$draft, $pending] = self::draft($rules, $llm);
            $written[$case->slug] = [
                'path' => $this->dataset->saveDraft($case->slug, $draft),
                'cargos' => count($draft['cargos']),
                'conferir' => $pending,
            ];
        }

        return $written;
    }

    /** @return array{0: array<string, mixed>, 1: int} rascunho e número de itens a conferir */
    public static function draft(Reading $rules, Reading $llm): array
    {
        $pending = 0;
        $draft = ['_instrucoes' => 'Rascunho: confira no edital, resolva os itens de _conferir e salve como esperado.json.'];
        $header = [
            'numero_edital' => [$rules->numeroEdital, $llm->numeroEdital],
            'inscricao_inicio' => [$rules->inscricaoInicio?->toDateString(), $llm->inscricaoInicio?->toDateString()],
            'inscricao_fim' => [$rules->inscricaoFim?->toDateString(), $llm->inscricaoFim?->toDateString()],
            'data_prova' => [$rules->dataProva?->toDateString(), $llm->dataProva?->toDateString()],
            'taxa_min_reais' => [self::reais($rules->taxaMin), self::reais($llm->taxaMin)],
            'taxa_max_reais' => [self::reais($rules->taxaMax), self::reais($llm->taxaMax)],
        ];
        foreach ($header as $field => [$r, $a]) {
            [$draft[$field], $check] = self::pick($r, $a);
            if ($check !== null) {
                $draft['_conferir'][$field] = $check;
                $pending++;
            }
        }

        $byKey = [];
        foreach (['regras' => $rules->cargos, 'ia' => $llm->cargos] as $origin => $cargos) {
            foreach ($cargos as $cargo) {
                $key = TextNormalizer::normalize($cargo->nome);
                if ($key !== GenericCargo::KEY) {
                    $byKey[$key][$origin] = $cargo;
                }
            }
        }

        $draft['cargos'] = [];
        foreach ($byKey as $sides) {
            $r = $sides['regras'] ?? null;
            $a = $sides['ia'] ?? null;
            $nome = ($a ?? $r)->nome ?? '';
            $cargo = ['nome' => $nome, '_fonte' => $r !== null && $a !== null ? 'regras+ia' : ($r !== null ? 'só regras' : 'só ia')];
            if ($r === null || $a === null) {
                $pending++;
            }
            $values = [
                'vagas' => [self::vagas($r), self::vagas($a)],
                'cadastro_reserva' => [$r?->cadastroReserva, $a?->cadastroReserva],
                'escolaridade' => [$r?->escolaridade?->value, $a?->escolaridade?->value],
                'salario_reais' => [self::reais($r->salario->base ?? $r?->salario?->total), self::reais($a->salario->base ?? $a?->salario?->total)],
                'jornada' => [$r?->jornada, $a?->jornada],
            ];
            foreach ($values as $field => [$x, $y]) {
                [$cargo[$field], $check] = $r !== null && $a !== null ? self::pick($x, $y) : [$x ?? $y, null];
                if ($check !== null) {
                    $cargo['_conferir'][$field] = $check;
                    $pending++;
                }
            }
            $draft['cargos'][] = $cargo;
        }

        return [$draft, $pending];
    }

    /** @return array{0: mixed, 1: array{regras: mixed, ia: mixed}|null} valor e, se divergem, as duas versões */
    private static function pick(mixed $rules, mixed $llm): array
    {
        if ($rules === $llm || $llm === null) {
            return [$rules, null];
        }
        if ($rules === null) {
            return [$llm, null];
        }

        return [null, ['regras' => $rules, 'ia' => $llm]];
    }

    /** Só cadastro reserva: as regras gravam vagas nulas e a IA, zero. Os dois viram 0. */
    private static function vagas(?RawCargo $cargo): ?int
    {
        return $cargo->vagas ?? ($cargo?->cadastroReserva ? 0 : null);
    }

    private static function reais(?int $cents): ?float
    {
        return $cents === null ? null : $cents / 100;
    }
}
