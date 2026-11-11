<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Contracts\Mutex;
use App\Domain\Notifications\EventRouting;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Transforma os eventos de concurso ainda não despachados em alertas para os interessados.
 *
 * - Um usuário recebe no máximo um alerta por concurso em cada lote (ex.: concurso novo que
 *   já chega com inscrições abertas gera só "novo concurso").
 * - Eventos mais velhos que o limite (ex.: reprocessamento antigo) são marcados sem alertar.
 */
final readonly class DispatchConcursoEvents
{
    /** Ordem de preferência quando vários eventos do mesmo concurso chegam juntos. */
    private const array RANK = [
        'novo_concurso' => 0,
        'edital_publicado' => 1,
        'inscricoes_abertas' => 2,
        'alteracao_favorito' => 3,
    ];

    public function __construct(
        private AlertAudience $audience,
        private ConcursoAlertFactory $messages,
        private DeliverAlert $deliver,
        private Mutex $mutex,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $maxEventAgeHours = 48,
        private int $batchSize = 200,
    ) {}

    /** @return array{events: int, alerts: int}|null null se outro processo já está despachando */
    public function __invoke(): ?array
    {
        return $this->mutex->tryRun('alerts:dispatch-events', 600, fn() => $this->dispatch());
    }

    /** @return array{events: int, alerts: int} */
    private function dispatch(): array
    {
        $now = CarbonImmutable::instance($this->clock->now());
        $events = ConcursoEvent::query()
            ->whereNull('dispatched_at')
            ->orderBy('id')
            ->limit($this->batchSize)
            ->with(['concurso.orgao', 'concurso.cargos'])
            ->get();
        if ($events->isEmpty()) {
            return ['events' => 0, 'alerts' => 0];
        }

        $users = User::query()->with('filterProfiles')->get();
        $alerts = 0;

        foreach ($events->groupBy('concurso_id') as $group) {
            /** @var Collection<int, ConcursoEvent> $group */
            $concurso = $group->first()?->concurso;
            $fresh = $group->filter(fn(ConcursoEvent $e) => $e->occurred_at->greaterThanOrEqualTo($now->subHours($this->maxEventAgeHours)));
            if ($concurso !== null && $fresh->isNotEmpty()) {
                $alerts += $this->alertGroup($fresh->values(), $concurso, $users);
            }

            ConcursoEvent::query()->whereKey($group->pluck('id'))->update(['dispatched_at' => $now]);
        }

        $this->logger->info('alerts.events.dispatched', ['events' => $events->count(), 'alerts' => $alerts]);

        return ['events' => $events->count(), 'alerts' => $alerts];
    }

    /**
     * @param  Collection<int, ConcursoEvent>  $events  do mesmo concurso, em ordem
     * @param  Collection<int, User>  $users
     */
    private function alertGroup(Collection $events, Concurso $concurso, Collection $users): int
    {
        $alerts = 0;
        foreach ($this->audience->for($concurso, $users) as $who) {
            if (! $who['matches'] && ! $who['favorito']) {
                continue;
            }
            // Um alerta por concurso e usuário neste lote: o tipo mais específico vence.
            $best = null;
            foreach ($events as $event) {
                $type = EventRouting::typeFor($event->type, $who['matches'], $who['favorito']);
                if ($type !== null && ($best === null || self::RANK[$type->value] < self::RANK[$best[1]->value])) {
                    $best = [$event, $type];
                }
            }
            if ($best !== null) {
                ($this->deliver)($who['user'], $this->messages->forEvent($best[0], $concurso, $best[1], $who['cargos']));
                $alerts++;
            }
        }

        return $alerts;
    }
}
