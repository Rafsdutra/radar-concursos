<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes\Rules;

use App\Domain\Concursos\Changes\ChangeRule;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Domain\Enums\ConcursoEventType;
use App\Domain\Support\Typed;

/** Alteração de remuneração de algum cargo já conhecido, ou da faixa do concurso. */
final class SalarioRule implements ChangeRule
{
    private const array FIELDS = ['salario_base', 'remuneracao_total', 'salario_min', 'salario_max'];

    public function detect(array $prev, array $curr): array
    {
        $cargos = $this->cargoChanges(Typed::maps($prev['cargos'] ?? []), Typed::maps($curr['cargos'] ?? []));

        if ($cargos === []
            && ! ChangedValue::changed($prev, $curr, 'salario_faixa_min')
            && ! ChangedValue::changed($prev, $curr, 'salario_faixa_max')) {
            return [];
        }

        return [new DetectedChange(ConcursoEventType::SalarioAlterado, ['cargos' => $cargos])];
    }

    /**
     * @param  list<array<string, mixed>>  $prev
     * @param  list<array<string, mixed>>  $curr
     * @return list<array{cargo: string, de: array<string, mixed>, para: array<string, mixed>}>
     */
    private function cargoChanges(array $prev, array $curr): array
    {
        $byName = [];
        foreach ($prev as $c) {
            $byName[Typed::string($c['nome'] ?? null)] = $c;
        }

        $changes = [];
        foreach ($curr as $c) {
            $nome = Typed::string($c['nome'] ?? null);
            $old = $byName[$nome] ?? null;
            if ($old === null) {
                continue;
            }
            foreach (self::FIELDS as $field) {
                if (($old[$field] ?? null) !== null && $old[$field] !== ($c[$field] ?? null)) {
                    $changes[] = [
                        'cargo' => $nome,
                        'de' => array_intersect_key($old, array_flip(self::FIELDS)),
                        'para' => array_intersect_key($c, array_flip(self::FIELDS)),
                    ];
                    break;
                }
            }
        }

        return $changes;
    }
}
