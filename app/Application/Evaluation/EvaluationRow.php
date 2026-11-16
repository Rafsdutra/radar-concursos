<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/** Resultado de um edital: uma pontuação por leitura (regras, ia, conciliado). */
final readonly class EvaluationRow
{
    /** @param  array<string, Score>  $scores */
    public function __construct(
        public string $slug,
        public bool $llmTruncated,
        public array $scores,
    ) {}
}
