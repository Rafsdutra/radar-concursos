<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes;

use App\Domain\Enums\ConcursoEventType;

/** Mudança relevante encontrada entre duas versões de um concurso. */
final readonly class DetectedChange
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public ConcursoEventType $type,
        public array $payload = [],
    ) {}
}
