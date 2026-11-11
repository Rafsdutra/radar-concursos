<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Models\Concurso;
use App\Models\User;
use App\Models\UserConcurso;
use Illuminate\Support\Collection;

/** Leitura do acompanhamento pessoal (favorito, status, anotações) de um usuário. */
final class TrackingLookup
{
    /**
     * @param  iterable<int>  $concursoIds
     * @return Collection<int, UserConcurso> indexado por concurso_id
     */
    public function forConcursos(User $user, iterable $concursoIds): Collection
    {
        $ids = Collection::make($concursoIds)->unique()->values();
        if ($ids->isEmpty()) {
            return new Collection();
        }

        return UserConcurso::query()
            ->where('user_id', $user->id)
            ->whereIn('concurso_id', $ids)
            ->get()
            ->keyBy('concurso_id');
    }

    public function forConcurso(User $user, Concurso $concurso): ?UserConcurso
    {
        return UserConcurso::query()->where('user_id', $user->id)->where('concurso_id', $concurso->id)->first();
    }

    public function favoritesCount(User $user): int
    {
        return UserConcurso::query()->where('user_id', $user->id)->where('favorito', true)->count();
    }
}
