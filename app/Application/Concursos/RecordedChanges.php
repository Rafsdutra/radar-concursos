<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Models\ConcursoEvent;

final readonly class RecordedChanges
{
    /** @param  list<ConcursoEvent>  $events */
    public function __construct(
        public array $events,
        public bool $versioned,
    ) {}
}
