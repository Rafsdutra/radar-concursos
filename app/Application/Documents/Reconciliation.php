<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\DTO\RawConcurso;

/** Comparação entre a extração do LLM e o que o concurso já tem. */
final readonly class Reconciliation
{
    /**
     * @param  RawConcurso|null  $fills  só os valores que podem entrar sem conflito (null = nada a aplicar)
     * @param  list<array{campo: string, cargo: string|null, atual: string|null, sugerido: string|null}>  $conflicts
     */
    public function __construct(
        public ?RawConcurso $fills,
        public array $conflicts,
        public int $filled,
        public int $agreed,
    ) {}

    public function hasConflicts(): bool
    {
        return $this->conflicts !== [];
    }
}
