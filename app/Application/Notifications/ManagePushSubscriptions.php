<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Contracts\AlertSender;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationType;
use App\Models\NotificationPreference;
use App\Models\User;
use Throwable;

/** Dispositivos com push (Web Push / VAPID) e o "enviar teste". */
final readonly class ManagePushSubscriptions
{
    public function __construct(private AlertSender $sender) {}

    public function subscribe(User $user, string $endpoint, ?string $publicKey, ?string $authToken, ?string $contentEncoding): void
    {
        $firstDevice = ! $user->pushSubscriptions()->exists();
        $user->updatePushSubscription($endpoint, $publicKey, $authToken, $contentEncoding);

        if ($firstDevice) {
            // Primeiro dispositivo: liga o push para os tipos que o usuário já recebe no app.
            $inApp = NotificationPreference::query()
                ->where('user_id', $user->id)
                ->where('channel', NotificationChannel::Database->value)
                ->where('enabled', true)
                ->pluck('notification_type');
            NotificationPreference::query()
                ->where('user_id', $user->id)
                ->where('channel', NotificationChannel::WebPush->value)
                ->whereIn('notification_type', $inApp->map(fn($t) => $t instanceof NotificationType ? $t->value : $t))
                ->update(['enabled' => true]);
        }
    }

    public function unsubscribe(User $user, string $endpoint): void
    {
        $user->deletePushSubscription($endpoint);
    }

    public function sendTest(User $user): void
    {
        if (! $this->sender->hasPushTarget($user)) {
            throw new BusinessRuleViolation('Ative o push neste dispositivo antes de enviar o teste.');
        }

        try {
            $this->sender->send($user, new AlertMessage(
                type: NotificationType::NovoConcurso,
                reference: 'teste',
                title: 'Teste do Radar de Concursos',
                body: 'Se você está lendo isto, o push está funcionando.',
                path: '/notificacoes',
            ), NotificationChannel::WebPush);
        } catch (Throwable $e) {
            throw new BusinessRuleViolation('Não foi possível enviar o push: ' . $e->getMessage(), previous: $e);
        }
    }
}
