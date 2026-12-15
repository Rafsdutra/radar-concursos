<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Models\Concurso;

/** Dois concursos que parecem o mesmo certame (a tem id menor que b). */
final readonly class DuplicatePair
{
    /** @param  list<string>  $signals  ver DuplicateSignals */
    public function __construct(
        public Concurso $a,
        public Concurso $b,
        public array $signals,
        public int $cargosEmComum,
    ) {}
}
