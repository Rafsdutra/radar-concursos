<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Contracts\AlertSender;
use App\Domain\Enums\DeliveryStatus;
use App\Domain\Enums\NotificationChannel;
use App\Models\ConcursoEvent;
use App\Models\NotificationDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Collection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resumo diário por e-mail: roda a cada hora e atende os usuários cujo horário do resumo
 * (digest_time, padrão 07:00 no fuso do usuário) cai na hora atual.
 *
 * O texto de cada alerta de concurso é refeito com os dados de agora: entre o alerta e o resumo o
 * concurso pode ter sido corrigido (título, órgão, prazo, etapa). Sem o concurso, vale o texto guardado.
 */
final readonly class SendDailyDigests
{
    public function __construct(
        private AlertSender $sender,
        private AlertAudience $audience,
        private ConcursoAlertFactory $factory,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  bool  $force  ignora o horário (comando manual)
     * @return int resumos enviados
     */
    public function __invoke(bool $force = false): int
    {
        $now = CarbonImmutable::instance($this->clock->now());
        $userIds = NotificationDelivery::query()
            ->where('status', DeliveryStatus::QueuedDigest->value)
            ->where('channel', NotificationChannel::Mail->value)
            ->distinct()->pluck('user_id');

        $sent = 0;
        foreach (User::query()->whereKey($userIds)->get() as $user) {
            $local = $now->setTimezone(new DateTimeZone($user->timezone ?: 'America/Sao_Paulo'));
            if (! $force && (int) $local->format('G') !== (int) substr((string) $user->digest_time, 0, 2)) {
                continue;
            }
            $sent += $this->sendFor($user, $now) ? 1 : 0;
        }

        return $sent;
    }

    private function sendFor(User $user, CarbonImmutable $now): bool
    {
        $deliveries = NotificationDelivery::query()
            ->where('user_id', $user->id)
            ->where('status', DeliveryStatus::QueuedDigest->value)
            ->where('channel', NotificationChannel::Mail->value)
            ->orderBy('id')
            ->get();
        if ($deliveries->isEmpty()) {
            return false;
        }

        $user->loadMissing('filterProfiles');
        $messages = array_values($deliveries->map(fn(NotificationDelivery $d) => $this->current($user, $d))
            ->sortByDesc(fn(AlertMessage $m) => $m->prioritario)
            ->all());

        try {
            $this->sender->sendDigest($user, $messages);
            NotificationDelivery::query()->whereKey($deliveries->pluck('id'))
                ->update(['status' => DeliveryStatus::Sent->value, 'sent_at' => $now, 'error' => null]);

            return true;
        } catch (Throwable $e) {
            // Continua na fila: tenta de novo no próximo resumo.
            $this->logger->warning('alert.digest.failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** O alerta com o texto refeito a partir do concurso como está agora. */
    private function current(User $user, NotificationDelivery $delivery): AlertMessage
    {
        $stored = AlertMessage::fromArray((array) $delivery->payload);
        $event = $delivery->concurso_event_id === null ? null
            : ConcursoEvent::query()->with(['concurso.orgao', 'concurso.cargos'])->find($delivery->concurso_event_id);
        $concurso = $event?->concurso;
        if ($event === null || $concurso === null) {
            return $stored;
        }
        $who = $this->audience->for($concurso, new Collection([$user]))[0] ?? null;

        return $this->factory->forEvent($event, $concurso, $stored->type, $who['cargos'] ?? [], $who['aConfirmar'] ?? false);
    }
}
