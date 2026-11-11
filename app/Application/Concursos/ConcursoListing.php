<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Domain\Filtering\FilterCriteria;
use App\Models\Concurso;
use App\Models\FilterProfile;
use App\Models\UserConcurso;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Resultado da listagem de concursos de um usuário. */
final readonly class ConcursoListing
{
    /**
     * @param  LengthAwarePaginator<int, Concurso>  $page
     * @param  Collection<int, UserConcurso>  $trackings  indexado por concurso_id
     * @param  array<string, int>  $counts  total por aba
     * @param  array<string, mixed>  $filters  filtros efetivos (com a aba resolvida)
     */
    public function __construct(
        public LengthAwarePaginator $page,
        public FilterCriteria $criteria,
        public ?FilterProfile $profile,
        public Collection $trackings,
        public array $counts,
        public array $filters,
    ) {}
}
