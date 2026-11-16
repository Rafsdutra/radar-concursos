<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Contracts\AlertSender;
use App\Domain\Enums\DeliveryStatus;
use App\Domain\Enums\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resumo diário por e-mail: roda a cada hora e atende os usuários cujo horário do resumo
 * (digest_time, padrão 07:00 no fuso do usuário) cai na hora atual.
 */
final readonly class SendDailyDigests
{
    public function __construct(
        private AlertSender $sender,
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

        $messages = array_values($deliveries->map(fn(NotificationDelivery $d) => AlertMessage::fromArray((array) $d->payload))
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
}
