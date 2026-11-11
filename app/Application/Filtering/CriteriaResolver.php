<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Contracts\InterestCriteriaRepository;
use App\Domain\Filtering\FilterCriteria;
use App\Models\FilterProfile;
use App\Models\User;

/**
 * Decide quais critérios a listagem usa: o perfil pedido (se for do usuário), senão o
 * perfil padrão do usuário, senão os critérios globais.
 */
final readonly class CriteriaResolver
{
    public function __construct(private InterestCriteriaRepository $globalCriteria) {}

    /** @return array{criteria: FilterCriteria, profile: FilterProfile|null} */
    public function resolve(User $user, ?int $profileId = null): array
    {
        $profile = null;
        if ($profileId !== null) {
            $profile = $user->filterProfiles()->find($profileId);
        }
        $profile ??= $user->filterProfiles()->where('is_default', true)->first();

        return [
            'criteria' => $profile !== null ? $profile->filter_criteria : $this->globalCriteria->get(),
            'profile' => $profile,
        ];
    }
}
