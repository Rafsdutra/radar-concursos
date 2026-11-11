<?php

declare(strict_types=1);

namespace App\Application\Calendar;

use App\Application\Concursos\ListConcursos;
use App\Application\Contracts\ConcursoSearch;
use App\Application\Filtering\CriteriaResolver;
use App\Domain\Enums\StatusPessoal;
use App\Models\Concurso;
use App\Models\FilterProfile;
use App\Models\User;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Calendário do mês: abertura e fim das inscrições e datas de prova.
 * Escopos: compatíveis com o perfil, favoritos ou "inscrito".
 */
final readonly class CalendarQuery
{
    public const string SCOPE_COMPATIVEIS = 'compativeis';

    public const string SCOPE_FAVORITOS = 'favoritos';

    public const string SCOPE_INSCRITOS = 'inscritos';

    public const array SCOPES = [self::SCOPE_COMPATIVEIS, self::SCOPE_FAVORITOS, self::SCOPE_INSCRITOS];

    public function __construct(
        private ConcursoSearch $search,
        private CriteriaResolver $criteria,
    ) {}

    /** @return array{events: list<CalendarEvent>, profile: FilterProfile|null} */
    public function month(User $user, CarbonImmutable $month, string $scope = self::SCOPE_COMPATIVEIS, ?int $profileId = null): array
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();
        $profile = null;

        $query = match ($scope) {
            self::SCOPE_FAVORITOS => $this->tracked($user, fn($q) => $q->where('favorito', true)),
            self::SCOPE_INSCRITOS => $this->tracked($user, fn($q) => $q->where('status_pessoal', StatusPessoal::Inscrito->value)),
            default => (function () use ($user, $profileId, &$profile): Builder {
                ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve($user, $profileId);

                return $this->search->build(['tab' => ConcursoSearch::TAB_PADRAO, 'status' => ['todos']], $criteria, $user->id)->reorder();
            })(),
        };

        $concursos = $query
            ->where(fn(Builder $q) => $q->whereBetween('concursos.inscricao_inicio', [$from, $to])
                ->orWhereBetween('concursos.inscricao_fim', [$from, $to])
                ->orWhereBetween('concursos.data_prova', [$from, $to]))
            ->with(ListConcursos::CARD_RELATIONS)
            ->limit(500)
            ->get();

        $events = [];
        foreach ($concursos as $c) {
            foreach ([
                CalendarEvent::INSCRICAO_INICIO => $c->inscricao_inicio,
                CalendarEvent::INSCRICAO_FIM => $c->inscricao_fim,
                CalendarEvent::PROVA => $c->data_prova,
            ] as $kind => $date) {
                if ($date !== null && $date->toDateString() >= $from && $date->toDateString() <= $to) {
                    $events[] = new CalendarEvent(CarbonImmutable::parse($date->toDateString()), $kind, $c);
                }
            }
        }
        usort($events, static fn(CalendarEvent $a, CalendarEvent $b) => [$a->date, $a->kind] <=> [$b->date, $b->kind]);

        return ['events' => $events, 'profile' => $profile];
    }

    /** @return list<array{id: int, nome: string}> perfis para o seletor */
    public function profiles(User $user): array
    {
        return $user->filterProfiles()->orderByDesc('is_default')->orderBy('nome')->get(['id', 'nome'])
            ->map(fn(FilterProfile $p) => ['id' => $p->id, 'nome' => $p->nome])->values()->all();
    }

    /**
     * @param  callable(Builder<UserConcurso>): mixed  $filter
     * @return Builder<Concurso>
     */
    private function tracked(User $user, callable $filter): Builder
    {
        $ids = UserConcurso::query()->where('user_id', $user->id);
        $filter($ids);

        return Concurso::query()->whereIn('concursos.id', $ids->select('concurso_id'));
    }
}
