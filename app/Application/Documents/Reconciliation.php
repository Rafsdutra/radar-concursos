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
     * @param  array<int, string>  $renames  cargo lido com nome quebrado → nome do edital segundo o LLM
     * @param  list<int>  $removals  cargos lidos por engano (o quadro do LLM prevaleceu)
     */
    public function __construct(
        public ?RawConcurso $fills,
        public array $conflicts,
        public int $filled,
        public int $agreed,
        public array $renames = [],
        public array $removals = [],
    ) {}

    public function changesCargos(): bool
    {
        return $this->renames !== [] || $this->removals !== [];
    }

    public function hasConflicts(): bool
    {
        return $this->conflicts !== [];
    }
}
