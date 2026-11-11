<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Contracts\AlertSender;
use App\Domain\Enums\DeliveryStatus;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationFrequency;
use App\Domain\Notifications\QuietHours;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Entrega um alerta a um usuário em cada canal que ele ativou para o tipo.
 *
 * - Idempotente: cada (usuário, tipo, referência, canal) gera no máximo uma entrega
 *   (chave única em notification_deliveries); repetir a chamada não reenvia.
 * - E-mail em "resumo diário" fica na fila do digest.
 * - Push no horário de silêncio é adiado para o fim do silêncio.
 */
final readonly class DeliverAlert
{
    public function __construct(
        private AlertSender $sender,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    /** @return int quantidade de canais efetivamente enviados agora */
    public function __invoke(User $user, AlertMessage $message): int
    {
        $prefs = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->where('notification_type', $message->type->value)
            ->where('enabled', true)
            ->get();

        $sent = 0;
        foreach ($prefs as $pref) {
            $delivery = $this->claim($user, $message, $pref->channel);
            if ($delivery === null) {
                continue; // já entregue (ou agendada) antes
            }
            $sent += $this->route($user, $message, $pref, $delivery) ? 1 : 0;
        }

        return $sent;
    }

    /** Envia uma entrega que estava adiada ou agendada (push após o silêncio). */
    public function sendPending(NotificationDelivery $delivery): bool
    {
        $user = $delivery->user;
        $message = AlertMessage::fromArray((array) $delivery->payload);

        return $this->send($user, $message, $delivery);
    }

    private function route(User $user, AlertMessage $message, NotificationPreference $pref, NotificationDelivery $delivery): bool
    {
        if ($pref->channel === NotificationChannel::Mail && $pref->frequency === NotificationFrequency::DigestDiario) {
            $delivery->update(['status' => DeliveryStatus::QueuedDigest]);

            return false;
        }

        if ($pref->channel === NotificationChannel::WebPush) {
            if (! $this->sender->hasPushTarget($user)) {
                $delivery->update(['status' => DeliveryStatus::Skipped, 'error' => 'Nenhum dispositivo com push ativado.']);

                return false;
            }
            $tz = new DateTimeZone($user->timezone ?: 'America/Sao_Paulo');
            $local = CarbonImmutable::instance($this->clock->now())->setTimezone($tz);
            $quiet = new QuietHours($user->quiet_hours_start, $user->quiet_hours_end);
            if ($quiet->isQuietAt($local)) {
                $delivery->update([
                    'status' => DeliveryStatus::Deferred,
                    // As colunas timestamp guardam a hora no fuso da aplicação.
                    'available_at' => CarbonImmutable::instance($quiet->endsAfter($local))->setTimezone(date_default_timezone_get()),
                ]);

                return false;
            }
        }

        return $this->send($user, $message, $delivery);
    }

    private function send(User $user, AlertMessage $message, NotificationDelivery $delivery): bool
    {
        try {
            $this->sender->send($user, $message, $delivery->channel);
            $delivery->update(['status' => DeliveryStatus::Sent, 'sent_at' => CarbonImmutable::instance($this->clock->now()), 'error' => null]);

            return true;
        } catch (Throwable $e) {
            $delivery->update(['status' => DeliveryStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            $this->logger->warning('alert.delivery.failed', [
                'user_id' => $user->id, 'channel' => $delivery->channel->value,
                'type' => $message->type->value, 'reference' => $message->reference, 'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /** Reserva a entrega pela chave de idempotência; null se já existir. */
    private function claim(User $user, AlertMessage $message, NotificationChannel $channel): ?NotificationDelivery
    {
        $key = NotificationDelivery::keyFor($user->id, $message->type, $message->reference, $channel);
        $now = CarbonImmutable::instance($this->clock->now());

        $inserted = NotificationDelivery::query()->insertOrIgnore([
            'user_id' => $user->id,
            'concurso_event_id' => $message->eventId,
            'notification_type' => $message->type->value,
            'channel' => $channel->value,
            'idempotency_key' => $key,
            'status' => DeliveryStatus::Pending->value,
            'payload' => json_encode($message->toArray(), JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $inserted === 0 ? null : NotificationDelivery::query()->where('idempotency_key', $key)->first();
    }
}
