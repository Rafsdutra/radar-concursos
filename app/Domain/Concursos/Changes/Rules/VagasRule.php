<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes\Rules;

use App\Domain\Concursos\Changes\ChangeRule;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Domain\Enums\ConcursoEventType;

final class VagasRule implements ChangeRule
{
    public function detect(array $prev, array $curr): array
    {
        return ChangedValue::changed($prev, $curr, 'vagas_total')
            ? [new DetectedChange(ConcursoEventType::VagasAlteradas, ['de' => $prev['vagas_total'], 'para' => $curr['vagas_total'] ?? null])]
            : [];
    }
}
