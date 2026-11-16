<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes\Rules;

use App\Domain\Concursos\Changes\ChangeRule;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Support\Typed;

/**
 * Mudança de status; além do evento genérico, sinaliza os marcos que viram alerta:
 * "previsto publicou edital" e "inscrições abertas".
 */
final class StatusRule implements ChangeRule
{
    public function detect(array $prev, array $curr): array
    {
        if ($prev['status'] === $curr['status']) {
            return [];
        }

        $de = ConcursoStatus::from(Typed::string($prev['status']));
        $para = ConcursoStatus::from(Typed::string($curr['status']));
        $changes = [new DetectedChange(ConcursoEventType::StatusAlterado, ['de' => $de->value, 'para' => $para->value])];

        $editalRank = (int) ConcursoStatus::EditalPublicado->rank();
        if ($de->rank() !== null && $de->rank() < $editalRank && $para->rank() !== null && $para->rank() >= $editalRank) {
            $changes[] = new DetectedChange(ConcursoEventType::EditalPublicado, ['de' => $de->value]);
        }
        if ($para === ConcursoStatus::InscricoesAbertas) {
            $changes[] = new DetectedChange(ConcursoEventType::InscricoesAbertas, ['ate' => $curr['inscricao_fim'] ?? null]);
        }

        return $changes;
    }
}
