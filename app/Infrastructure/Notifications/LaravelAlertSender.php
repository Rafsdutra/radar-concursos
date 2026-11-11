<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Contracts\AlertSender;
use App\Application\Notifications\AlertMessage;
use App\Domain\Enums\NotificationChannel;
use App\Models\User;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\WebPushChannel;
use RuntimeException;

/**
 * Entrega via Laravel Notifications. O push vai direto pelo WebPushChannel para conferir os
 * relatórios: se nenhum dispositivo aceitar, a entrega conta como falha (subscriptions
 * expiradas, HTTP 404/410, são apagadas pelo próprio canal).
 */
final readonly class LaravelAlertSender implements AlertSender
{
    public function __construct(
        private WebPushChannel $webPush,
        private string $appUrl,
    ) {}

    public function send(User $user, AlertMessage $message, NotificationChannel $channel): void
    {
        match ($channel) {
            NotificationChannel::Database => $user->notifyNow(new AlertNotification($message, ['database', 'broadcast'], $this->appUrl)),
            NotificationChannel::Mail => $user->notifyNow(new AlertNotification($message, ['mail'], $this->appUrl)),
            NotificationChannel::WebPush => $this->push($user, $message),
        };
    }

    public function sendDigest(User $user, array $messages): void
    {
        $user->notifyNow(new DigestNotification($messages, $this->appUrl));
    }

    public function hasPushTarget(User $user): bool
    {
        return $user->pushSubscriptions()->exists();
    }

    private function push(User $user, AlertMessage $message): void
    {
        $reports = $this->webPush->send($user, new AlertNotification($message, [WebPushChannel::class], $this->appUrl));
        if ($reports === []) {
            throw new RuntimeException('Nenhum dispositivo com push ativado.');
        }

        $ok = array_filter($reports, static fn(MessageSentReport $r) => $r->isSuccess());
        if ($ok === []) {
            throw new RuntimeException('Push recusado: ' . mb_substr((string) $reports[0]->getReason(), 0, 300));
        }
    }
}
