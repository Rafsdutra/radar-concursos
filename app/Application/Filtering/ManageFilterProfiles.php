<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Contracts\TransactionRunner;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Filtering\FilterCriteria;
use App\Models\FilterProfile;
use App\Models\User;

/**
 * Casos de uso dos perfis de filtro: o usuário tem de 1 a 20 perfis e exatamente um padrão.
 */
final readonly class ManageFilterProfiles
{
    public const int MAX_PROFILES = 20;

    public function __construct(private TransactionRunner $transactions) {}

    public function create(User $user, string $nome, bool $notify, bool $isDefault, FilterCriteria $criteria): FilterProfile
    {
        if ($user->filterProfiles()->count() >= self::MAX_PROFILES) {
            throw new BusinessRuleViolation('Limite de ' . self::MAX_PROFILES . ' perfis atingido.');
        }

        return $this->transactions->run(function () use ($user, $nome, $notify, $isDefault, $criteria): FilterProfile {
            $profile = $user->filterProfiles()->create([
                'nome' => $nome,
                'notify' => $notify,
                'is_default' => false,
                'criteria' => $criteria->toArray(),
            ]);
            // O primeiro perfil é sempre o padrão.
            if ($isDefault || $user->filterProfiles()->count() === 1) {
                $this->makeDefault($user, $profile);
            }

            return $profile;
        });
    }

    public function update(User $user, FilterProfile $profile, string $nome, bool $notify, bool $isDefault, FilterCriteria $criteria): void
    {
        $this->assertOwner($user, $profile);

        $this->transactions->run(function () use ($user, $profile, $nome, $notify, $isDefault, $criteria): void {
            $profile->update(['nome' => $nome, 'notify' => $notify, 'criteria' => $criteria->toArray()]);
            if ($isDefault) {
                $this->makeDefault($user, $profile);
            }
        });
    }

    public function delete(User $user, FilterProfile $profile): void
    {
        $this->assertOwner($user, $profile);
        if ($user->filterProfiles()->count() <= 1) {
            throw new BusinessRuleViolation('Você precisa manter pelo menos um perfil.');
        }

        $this->transactions->run(function () use ($user, $profile): void {
            $wasDefault = $profile->is_default;
            $profile->delete();
            if ($wasDefault) {
                $next = $user->filterProfiles()->orderBy('id')->first();
                if ($next !== null) {
                    $this->makeDefault($user, $next);
                }
            }
        });
    }

    private function makeDefault(User $user, FilterProfile $profile): void
    {
        $user->filterProfiles()->whereKeyNot($profile->id)->update(['is_default' => false]);
        $profile->forceFill(['is_default' => true])->save();
    }

    private function assertOwner(User $user, FilterProfile $profile): void
    {
        if ($profile->user_id !== $user->id) {
            throw new ProfileNotFound();
        }
    }
}
