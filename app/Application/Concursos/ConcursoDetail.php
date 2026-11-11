<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Domain\Filtering\FilterCriteria;
use App\Models\Concurso;
use App\Models\FilterProfile;
use App\Models\UserConcurso;

final readonly class ConcursoDetail
{
    public function __construct(
        public Concurso $concurso,
        public FilterCriteria $criteria,
        public ?FilterProfile $profile,
        public ?UserConcurso $tracking,
    ) {}
}
