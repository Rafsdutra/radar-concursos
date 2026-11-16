<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Concursos\CargoMerger;
use App\Domain\Enums\DataAuthority;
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
 * Campos definidos por autoridade maior (edital, revisão manual) não são sobrescritos, e uma lista
 * de cargos lida do edital não ganha cargos novos de quem tem autoridade menor.
 */
final class CargoSynchronizer
{
    public const string PLACEHOLDER = 'Vários cargos';

    public function sync(Concurso $concurso, RawConcurso $raw, DataAuthority $authority = DataAuthority::Fonte): void
    {
        /** @var Collection<string, Cargo> $cargos */
        $cargos = $concurso->cargos()->get()->keyBy('nome_normalizado');
        $placeholderKey = TextNormalizer::normalize(self::PLACEHOLDER);
        $singleLevel = $this->singleLevel($raw->escolaridades);

        if ($raw->cargos !== [] && $cargos->has($placeholderKey)) {
            $cargos->get($placeholderKey)?->delete();
            $cargos->forget($placeholderKey);
        }

        // Lista de cargos lida do edital (ou revisada): quem só noticia completa os cargos que já
        // existem, mas não acrescenta outros (seriam o mesmo cargo com outro nome).
        $listAuthority = (int) $cargos->map(fn(Cargo $c) => CargoMerger::authority($c))->max();
        $closedList = $authority === DataAuthority::Fonte && $listAuthority > DataAuthority::Fonte->value;

        foreach ($raw->cargos as $rc) {
            $key = TextNormalizer::normalize($rc->nome);
            if ($closedList && ! $cargos->has($key)) {
                continue;
            }
            $cargo = $cargos->get($key) ?? new Cargo(['concurso_id' => $concurso->id, 'nome' => mb_substr($rc->nome, 0, 255)]);
            /** @var array<string, int> $stamps */
            $stamps = (array) ($cargo->field_authority ?? []);
            $can = static fn(string $field) => $authority->canOverwrite($stamps, $field);
            $touched = [];

            if ($rc->vagas !== null && $can('vagas')) {
                $cargo->vagas = $rc->vagas;
                $touched[] = 'vagas';
            }
            $cargo->cadastro_reserva = $cargo->cadastro_reserva || $rc->cadastroReserva;
            $escolaridade = $rc->escolaridade ?? EscolaridadeParser::inferFromCargo($rc->nome) ?? $singleLevel;
            if ($escolaridade !== null && ($cargo->escolaridade === null || $rc->escolaridade !== null) && $can('escolaridade')) {
                $cargo->escolaridade = $escolaridade;
                if ($rc->escolaridade !== null) {
                    $touched[] = 'escolaridade';
                }
            }
            if ($rc->formacao !== null && $can('formacao')) {
                $cargo->formacao_declarada = $rc->formacao;
                $touched[] = 'formacao';
            }
            if ($rc->salario !== null && ! $rc->salario->isUnknown() && $can('salario')) {
                $this->applyOwnSalary($cargo, $rc->salario);
                $touched[] = 'salario';
            }
            foreach (['jornada' => $rc->jornada, 'area' => $rc->area, 'lotacao' => $rc->lotacao] as $field => $value) {
                if ($value !== null && $can($field)) {
                    $cargo->setAttribute($field, $value);
                    $touched[] = $field;
                }
            }
            foreach ($touched as $field) {
                $stamps = $authority->stamp($stamps, $field);
            }
            $cargo->field_authority = $stamps;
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
