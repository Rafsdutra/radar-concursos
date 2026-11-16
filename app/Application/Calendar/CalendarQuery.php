<?php

declare(strict_types=1);

namespace App\Application\Calendar;

use App\Application\Contracts\CalendarSource;
use App\Application\Filtering\CriteriaResolver;
use App\Domain\Enums\StatusPessoal;
use App\Models\FilterProfile;
use App\Models\User;
use Carbon\CarbonImmutable;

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
        private CalendarSource $source,
        private CriteriaResolver $criteria,
    ) {}

    /** @return array{events: list<CalendarEvent>, profile: FilterProfile|null} */
    public function month(User $user, CarbonImmutable $month, string $scope = self::SCOPE_COMPATIVEIS, ?int $profileId = null): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $profile = null;

        $concursos = match ($scope) {
            self::SCOPE_FAVORITOS => $this->source->tracked($user->id, null, $from, $to),
            self::SCOPE_INSCRITOS => $this->source->tracked($user->id, StatusPessoal::Inscrito, $from, $to),
            default => (function () use ($user, $profileId, $from, $to, &$profile): array {
                ['criteria' => $criteria, 'profile' => $profile] = $this->criteria->resolve($user, $profileId);

                return $this->source->compatible($criteria, $user->id, $from, $to);
            })(),
        };

        [$fromDate, $toDate] = [$from->toDateString(), $to->toDateString()];
        $events = [];
        foreach ($concursos as $c) {
            foreach ([
                CalendarEvent::INSCRICAO_INICIO => $c->inscricao_inicio,
                CalendarEvent::INSCRICAO_FIM => $c->inscricao_fim,
                CalendarEvent::PROVA => $c->data_prova,
            ] as $kind => $date) {
                if ($date !== null && $date->toDateString() >= $fromDate && $date->toDateString() <= $toDate) {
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
        return array_values($user->filterProfiles()->orderByDesc('is_default')->orderBy('nome')->get(['id', 'nome'])
            ->map(fn(FilterProfile $p) => ['id' => $p->id, 'nome' => $p->nome])->all());
    }
}
