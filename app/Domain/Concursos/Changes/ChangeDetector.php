<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes;

use App\Domain\Concursos\Changes\Rules\InscricaoPeriodRule;
use App\Domain\Concursos\Changes\Rules\ProvaDateRule;
use App\Domain\Concursos\Changes\Rules\SalarioRule;
use App\Domain\Concursos\Changes\Rules\StatusRule;
use App\Domain\Concursos\Changes\Rules\VagasRule;

/**
 * Compara dois snapshots de um concurso aplicando um conjunto de regras (aberto para
 * extensão: uma nova regra é uma nova classe, sem alterar as existentes).
 *
 * Formato do snapshot: status, inscricao_inicio, inscricao_fim, data_prova, taxa_min, taxa_max,
 * numero_edital, url_edital, banca_id, vagas_total, salario_faixa_min, salario_faixa_max,
 * cargos (list<{nome, vagas, cr, escolaridade, salario_base, remuneracao_total, salario_min, salario_max}>),
 * documentos (list<string>).
 */
final readonly class ChangeDetector
{
    /** @var list<ChangeRule> */
    private array $rules;

    /** @param  iterable<ChangeRule>|null  $rules */
    public function __construct(?iterable $rules = null)
    {
        $this->rules = $rules === null ? self::defaultRules() : array_values([...$rules]);
    }

    /** @return list<ChangeRule> */
    public static function defaultRules(): array
    {
        return [new StatusRule(), new InscricaoPeriodRule(), new ProvaDateRule(), new VagasRule(), new SalarioRule()];
    }

    /**
     * @param  array<string, mixed>  $prev
     * @param  array<string, mixed>  $curr
     * @return list<DetectedChange>
     */
    public function diff(array $prev, array $curr): array
    {
        $changes = [];
        foreach ($this->rules as $rule) {
            array_push($changes, ...$rule->detect($prev, $curr));
        }

        return $changes;
    }

    /** @param  array<string, mixed>  $snapshot */
    public function hash(array $snapshot): string
    {
        return hash('sha256', (string) json_encode($snapshot));
    }
}
