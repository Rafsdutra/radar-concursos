<?php

declare(strict_types=1);

namespace App\Domain\Filtering;

use App\Domain\Enums\Esfera;

/**
 * O que o filtro de interesse precisa saber do concurso de um cargo.
 */
final readonly class ConcursoFacts
{
    public function __construct(
        public ?string $uf,
        public Esfera $esfera,
        public ?int $municipioId = null,
        public string $titulo = '',
    ) {}
}
