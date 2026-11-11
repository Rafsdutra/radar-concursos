<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\Geography;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Models\Banca;
use App\Models\FilterProfile;
use App\Models\User;

/** Opções dos filtros da listagem (selects, perfis do usuário e o município escolhido). */
final readonly class ListingFilterOptions
{
    public function __construct(private Geography $geography) {}

    /** @return array<string, mixed> */
    public function __invoke(User $user, ?int $municipioId = null): array
    {
        return [
            'ufs' => $this->geography->ufs(),
            'esferas' => Esfera::options(),
            // "Técnico" é tratado como nível médio na listagem.
            'escolaridades' => array_values(array_filter(
                Escolaridade::options(),
                static fn(array $o) => $o['value'] !== Escolaridade::Tecnico->value,
            )),
            'status' => [
                ['value' => 'ativos', 'label' => 'Em andamento'],
                ...ConcursoStatus::options(),
                ['value' => 'todos', 'label' => 'Todos'],
            ],
            'bancas' => Banca::query()->where('ativa', true)->orderBy('nome')->get(['id', 'nome', 'sigla'])
                ->map(fn(Banca $b) => ['id' => $b->id, 'nome' => $b->nome, 'sigla' => $b->sigla])
                ->values()->all(),
            'profiles' => $user->filterProfiles()->orderByDesc('is_default')->orderBy('nome')->get(['id', 'nome', 'is_default'])
                ->map(fn(FilterProfile $p) => ['id' => $p->id, 'nome' => $p->nome, 'is_default' => $p->is_default])
                ->values()->all(),
            'municipio' => $municipioId === null ? null : ($this->geography->municipiosByIds([$municipioId])[0] ?? null),
        ];
    }
}
