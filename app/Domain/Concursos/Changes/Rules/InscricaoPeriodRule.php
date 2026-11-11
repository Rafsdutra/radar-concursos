<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes\Rules;

use App\Domain\Concursos\Changes\ChangeRule;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Domain\Enums\ConcursoEventType;

/** Prorrogação, reabertura ou antecipação do período de inscrição. */
final class InscricaoPeriodRule implements ChangeRule
{
    public function detect(array $prev, array $curr): array
    {
        if (! ChangedValue::changed($prev, $curr, 'inscricao_inicio') && ! ChangedValue::changed($prev, $curr, 'inscricao_fim')) {
            return [];
        }

        return [new DetectedChange(ConcursoEventType::DatasInscricaoAlteradas, [
            'de' => ['inicio' => $prev['inscricao_inicio'] ?? null, 'fim' => $prev['inscricao_fim'] ?? null],
            'para' => ['inicio' => $curr['inscricao_inicio'] ?? null, 'fim' => $curr['inscricao_fim'] ?? null],
        ])];
    }
}
