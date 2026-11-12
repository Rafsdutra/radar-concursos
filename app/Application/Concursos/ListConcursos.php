<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\ConcursoSearch;
use App\Application\Contracts\CountCache;
use App\Application\Filtering\CriteriaResolver;
use App\Application\Tracking\TrackingLookup;
use App\Models\User;

/**
 * Listagem de concursos com o perfil de filtro escolhido (ou o padrão), contagem por aba e
 * o acompanhamento pessoal de cada item da página.
 */
final readonly class ListConcursos
{
    /** Relações que os cards da listagem exibem. */
    public const array CARD_RELATIONS = ['orgao:id,nome', 'municipio:ibge_id,nome', 'banca:id,nome,sigla', 'cargos'];

    public const array TABS = [ConcursoSearch::TAB_PADRAO, ConcursoSearch::TAB_DESCONHECIDO, ConcursoSearch::TAB_TODOS];

    public function __construct(
        private ConcursoSearch $search,
        private CriteriaResolver $criteria,
        private TrackingLookup $trackings,
        private CountCache $counts,
    ) {}

    /** @param  array<string, mixed>  $filters  filtros validados da listagem */
    public function __invoke(User $user, array $filters, int $perPage = 20): ConcursoListing
    {
        $tab = (string) ($filters['tab'] ?? ConcursoSearch::TAB_PADRAO);
        $filters = [...$filters, 'tab' => $tab];
        ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve(
            $user,
            isset($filters['perfil']) ? (int) $filters['perfil'] : null,
        );

        $page = $this->search->build($filters, $criteria, $user->id)
            ->with(self::CARD_RELATIONS)
            ->paginate($perPage);

        $counts = [];
        foreach (self::TABS as $t) {
            $counts[$t] = $t === $tab
                ? $page->total()
                : $this->counts->remember(
                    'tab:' . json_encode([$user->id, $criteria->toArray(), [...$filters, 'tab' => $t, 'page' => null]]),
                    [CountCache::CONCURSOS, "user:{$user->id}"],
                    fn() => $this->search->build([...$filters, 'tab' => $t], $criteria, $user->id)->count(),
                );
        }

        return new ConcursoListing(
            page: $page,
            criteria: $criteria,
            profile: $profile,
            trackings: $this->trackings->forConcursos($user, $page->getCollection()->pluck('id')),
            counts: $counts,
            filters: $filters,
        );
    }
}
