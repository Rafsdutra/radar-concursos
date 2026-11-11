<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

use App\Application\Collection\DTO\RawConcurso;
use App\Domain\Enums\Escolaridade;
use App\Domain\Normalization\EscolaridadeParser;
use App\Domain\Normalization\SalaryInfo;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Cargo;
use App\Models\Concurso;
use Illuminate\Support\Collection;

/**
 * Etapa 4: incorpora os cargos informados pela fonte (nunca apaga os já conhecidos),
 * cria um cargo genérico quando a fonte não lista nenhum e estima salários pela faixa do concurso.
 */
final class CargoSynchronizer
{
    public const string PLACEHOLDER = 'Vários cargos';

    public function sync(Concurso $concurso, RawConcurso $raw): void
    {
        /** @var Collection<string, Cargo> $cargos */
        $cargos = $concurso->cargos()->get()->keyBy('nome_normalizado');
        $placeholderKey = TextNormalizer::normalize(self::PLACEHOLDER);
        $singleLevel = $this->singleLevel($raw->escolaridades);

        if ($raw->cargos !== [] && $cargos->has($placeholderKey)) {
            $cargos->get($placeholderKey)?->delete();
            $cargos->forget($placeholderKey);
        }

        foreach ($raw->cargos as $rc) {
            $key = TextNormalizer::normalize($rc->nome);
            $cargo = $cargos->get($key) ?? new Cargo(['concurso_id' => $concurso->id, 'nome' => mb_substr($rc->nome, 0, 255)]);

            if ($rc->vagas !== null) {
                $cargo->vagas = $rc->vagas;
            }
            $cargo->cadastro_reserva = $cargo->cadastro_reserva || $rc->cadastroReserva;
            $escolaridade = $rc->escolaridade ?? EscolaridadeParser::inferFromCargo($rc->nome) ?? $singleLevel;
            if ($escolaridade !== null && ($cargo->escolaridade === null || $rc->escolaridade !== null)) {
                $cargo->escolaridade = $escolaridade;
            }
            if ($rc->formacao !== null) {
                $cargo->formacao_declarada = $rc->formacao;
            }
            if ($rc->salario !== null && ! $rc->salario->isUnknown()) {
                $this->applyOwnSalary($cargo, $rc->salario);
            }
            foreach (['jornada' => $rc->jornada, 'area' => $rc->area, 'lotacao' => $rc->lotacao] as $field => $value) {
                if ($value !== null) {
                    $cargo->setAttribute($field, $value);
                }
            }
            $cargo->save();
            $cargos->put($key, $cargo);
        }

        if ($cargos->isEmpty()) {
            $placeholder = new Cargo([
                'concurso_id' => $concurso->id,
                'nome' => self::PLACEHOLDER,
                'escolaridade' => $this->highestLevel($raw->escolaridades),
                'confianca' => 0.3,
            ]);
            $placeholder->save();
            $cargos->put($placeholderKey, $placeholder);
        }

        $this->estimateSalaries($concurso, $cargos, ! $cargos->has($placeholderKey) && $cargos->count() === 1, $singleLevel);
    }

    /**
     * Cargo sem salário próprio recebe a faixa do concurso como estimativa (teto);
     * com um único cargo, a faixa do concurso é a do cargo.
     *
     * @param  Collection<string, Cargo>  $cargos
     */
    private function estimateSalaries(Concurso $concurso, Collection $cargos, bool $single, ?Escolaridade $singleLevel): void
    {
        $faixaMin = $concurso->salario_faixa_min;
        $faixaMax = $concurso->salario_faixa_max;

        foreach ($cargos as $cargo) {
            $hasOwn = ! $cargo->salario_estimado
                && ($cargo->salario_base !== null || $cargo->remuneracao_total !== null || $cargo->salario_min !== null || $cargo->salario_max !== null);

            if (! $hasOwn && ($faixaMin !== null || $faixaMax !== null)) {
                $cargo->salario_min = $faixaMin;
                $cargo->salario_max = $faixaMax;
                $cargo->salario_estimado = ! $single;
                if ($single && $faixaMin !== null && $faixaMin === $faixaMax) {
                    $cargo->salario_base = $faixaMin;
                    $cargo->remuneracao_total = $faixaMin;
                }
                $hasOwn = $single;
            }

            $cargo->salario_desconhecido = ! $hasOwn;
            $cargo->escolaridade ??= EscolaridadeParser::inferFromCargo($cargo->nome) ?? $singleLevel;
            if ($cargo->isDirty()) {
                $cargo->save();
            }
        }
    }

    private function applyOwnSalary(Cargo $cargo, SalaryInfo $s): void
    {
        $cargo->salario_base = $s->base;
        $cargo->remuneracao_total = $s->total;
        $cargo->salario_min = $s->min;
        $cargo->salario_max = $s->max;
        $cargo->salario_estimado = false;
        $cargo->salario_texto = $s->text !== null ? mb_substr($s->text, 0, 255) : null;
    }

    /** @param  list<Escolaridade>  $levels */
    private function singleLevel(array $levels): ?Escolaridade
    {
        $unique = array_values(array_unique(array_map(static fn(Escolaridade $e) => $e->value, $levels)));

        return count($unique) === 1 ? Escolaridade::from($unique[0]) : null;
    }

    /** @param  list<Escolaridade>  $levels */
    private function highestLevel(array $levels): ?Escolaridade
    {
        foreach ([Escolaridade::Superior, Escolaridade::Tecnico, Escolaridade::Medio, Escolaridade::Fundamental] as $level) {
            if (in_array($level, $levels, true)) {
                return $level;
            }
        }

        return null;
    }
}
