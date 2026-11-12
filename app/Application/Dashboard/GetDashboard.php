<?php

declare(strict_types=1);

namespace App\Application\Dashboard;

use App\Application\Concursos\ListConcursos;
use App\Application\Contracts\ConcursoSearch;
use App\Application\Contracts\CountCache;
use App\Application\Contracts\Geography;
use App\Application\Filtering\CriteriaResolver;
use App\Application\Tracking\TrackingLookup;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Filtering\FilterCriteria;
use App\Models\Concurso;
use App\Models\User;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Psr\Clock\ClockInterface;

/**
 * Início: números do perfil padrão do usuário, prazos da semana, favoritos e mapa por UF.
 */
final readonly class GetDashboard
{
    private const int PRAZO_DIAS = 7;

    private const int LIMITE = 5;

    public function __construct(
        private ConcursoSearch $search,
        private CriteriaResolver $criteria,
        private TrackingLookup $trackings,
        private Geography $geography,
        private ClockInterface $clock,
        private CountCache $counts,
    ) {}

    public function __invoke(User $user): DashboardData
    {
        ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve($user);
        $now = CarbonImmutable::instance($this->clock->now());
        $base = fn(array $filters = []): Builder => $this->search->build(['tab' => ConcursoSearch::TAB_PADRAO, ...$filters], $criteria, $user->id);

        $prazos = $base(['prazo' => self::PRAZO_DIAS])
            ->reorder()->orderBy('inscricao_fim')
            ->with(ListConcursos::CARD_RELATIONS)
            ->limit(self::LIMITE)->get();

        $favoritos = Concurso::query()
            ->whereIn('id', UserConcurso::query()->where('user_id', $user->id)->where('favorito', true)->select('concurso_id'))
            ->orderByRaw('inscricao_fim asc nulls last')
            ->with(ListConcursos::CARD_RELATIONS)
            ->limit(self::LIMITE)->get();

        return new DashboardData(
            criteria: $criteria,
            profile: $profile,
            stats: [
                // Contagens do perfil: cache até os dados mudarem (ou 5 min); "novos" mudam por hora.
                ...$this->counts->remember(
                    'dashboard:' . json_encode([$user->id, $criteria->toArray(), $now->format('Y-m-d H')]),
                    [CountCache::CONCURSOS, "user:{$user->id}"],
                    fn() => [
                        'novos_24h' => $base(['descobertos_desde' => $now->subDay()])->count(),
                        'novos_7d' => $base(['descobertos_desde' => $now->subDays(7)])->count(),
                        'inscricoes_abertas' => $base(['status' => [ConcursoStatus::InscricoesAbertas->value]])->count(),
                        'prazos_semana' => $base(['prazo' => self::PRAZO_DIAS])->count(),
                        'a_confirmar' => $this->search->build(['tab' => ConcursoSearch::TAB_DESCONHECIDO], $criteria, $user->id)->count(),
                    ],
                ),
                'favoritos' => $this->trackings->favoritesCount($user),
            ],
            prazos: $prazos,
            favoritos: $favoritos,
            trackings: $this->trackings->forConcursos($user, $prazos->pluck('id')->merge($favoritos->pluck('id'))),
            porUf: $this->porUf($criteria, $user),
        );
    }

    /** @return list<array{uf: string, total: int}> */
    private function porUf(FilterCriteria $criteria, User $user): array
    {
        $counts = $this->search->countByUf(['tab' => ConcursoSearch::TAB_PADRAO], $criteria, $user->id);

        $rows = array_map(
            static fn(string $uf) => ['uf' => $uf, 'total' => (int) ($counts[$uf] ?? 0)],
            $this->geography->monitoredUfs(),
        );
        $rows[] = ['uf' => 'BR', 'total' => (int) ($counts[''] ?? 0)];

        return $rows;
    }
}
