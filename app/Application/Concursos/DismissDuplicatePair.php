<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Exceptions\BusinessRuleViolation;
use App\Models\ConcursoDuplicateDismissal;

/** Caso de uso: marcar dois concursos como "não são o mesmo" (o par sai do relatório de duplicados). */
final readonly class DismissDuplicatePair
{
    public function __invoke(int $a, int $b, ?int $userId): void
    {
        if ($a === $b) {
            throw new BusinessRuleViolation('Escolha dois concursos diferentes.');
        }

        ConcursoDuplicateDismissal::query()->firstOrCreate(
            ['concurso_a_id' => min($a, $b), 'concurso_b_id' => max($a, $b)],
            ['dismissed_by' => $userId],
        );
    }
}
