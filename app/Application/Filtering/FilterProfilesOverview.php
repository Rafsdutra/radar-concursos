<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Geography\MunicipioRef;
use App\Domain\Filtering\FilterCriteria;
use App\Models\FilterProfile;

final readonly class FilterProfilesOverview
{
    /**
     * @param  list<array{profile: FilterProfile, counts: array{padrao: int, desconhecido: int}}>  $profiles
     * @param  list<MunicipioRef>  $municipios  municípios citados nos perfis (rótulos do formulário)
     */
    public function __construct(
        public array $profiles,
        public FilterCriteria $defaults,
        public array $municipios,
    ) {}
}
