<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Filtering\CriteriaResolver;
use App\Application\Tracking\TrackingLookup;
use App\Models\Concurso;
use App\Models\User;

/** Página do concurso: dados completos, fontes, eventos e o filtro avaliado por cargo. */
final readonly class GetConcursoDetail
{
    public function __construct(
        private CriteriaResolver $criteria,
        private TrackingLookup $trackings,
    ) {}

    public function __invoke(User $user, Concurso $concurso, ?int $profileId = null): ConcursoDetail
    {
        ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve($user, $profileId);

        $concurso->load([
            'orgao', 'municipio', 'banca', 'cargos', 'documents',
            'events.source:id,nome', 'concursoSources.source:id,nome',
        ]);

        return new ConcursoDetail($concurso, $criteria, $profile, $this->trackings->forConcurso($user, $concurso));
    }
}
