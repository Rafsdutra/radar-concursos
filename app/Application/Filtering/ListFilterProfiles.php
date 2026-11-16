<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Contracts\Geography;
use App\Application\Contracts\InterestCriteriaRepository;
use App\Models\FilterProfile;
use App\Models\User;

/** Perfis do usuário com a contagem atual de cada um e os critérios globais como modelo. */
final readonly class ListFilterProfiles
{
    public function __construct(
        private CriteriaMatchCounter $counter,
        private InterestCriteriaRepository $globalCriteria,
        private Geography $geography,
    ) {}

    public function __invoke(User $user): FilterProfilesOverview
    {
        $profiles = $user->filterProfiles()->orderByDesc('is_default')->orderBy('nome')->get();

        $municipioIds = array_values($profiles
            ->flatMap(fn(FilterProfile $p) => $p->filter_criteria->municipios)
            ->unique()->all());

        return new FilterProfilesOverview(
            profiles: array_values($profiles
                ->map(fn(FilterProfile $p) => ['profile' => $p, 'counts' => ($this->counter)($p->filter_criteria, $user)])
                ->all()),
            defaults: $this->globalCriteria->get(),
            municipios: $this->geography->municipiosByIds($municipioIds),
        );
    }
}
