<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Evaluation\EvaluationCase;

/** Porta: editais de avaliação (texto, resposta guardada da IA e gabarito). */
interface EvaluationDataset
{
    /** @return list<EvaluationCase> */
    public function cases(?string $only = null): array;

    /**
     * Grava o rascunho do gabarito (`esperado.rascunho.json`) para conferência humana.
     *
     * @param  array<string, mixed>  $draft
     */
    public function saveDraft(string $slug, array $draft): string;
}
