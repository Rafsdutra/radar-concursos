<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes\Rules;

use App\Domain\Concursos\Changes\ChangeRule;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Domain\Enums\ConcursoEventType;

final class ProvaDateRule implements ChangeRule
{
    public function detect(array $prev, array $curr): array
    {
        return ChangedValue::changed($prev, $curr, 'data_prova')
            ? [new DetectedChange(ConcursoEventType::DataProvaAlterada, ['de' => $prev['data_prova'], 'para' => $curr['data_prova'] ?? null])]
            : [];
    }
}
