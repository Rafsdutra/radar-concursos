<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Models\Concurso;
use App\Models\ConcursoEvent;

final readonly class ProcessResult
{
    /** @param  list<ConcursoEvent>  $events */
    public function __construct(
        public Concurso $concurso,
        public bool $created,
        public bool $changed,
        public array $events = [],
    ) {}
}
