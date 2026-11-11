<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Notifications\AlertMessage;
use App\Models\User;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Um alerta em um conjunto de canais do Laravel. O canal "database" vem sempre com
 * "broadcast", para o sininho atualizar em tempo real (Reverb).
 */
final class AlertNotification extends Notification
{
    /** @param  list<string>  $channels */
    public function __construct(
        public readonly AlertMessage $message,
        private readonly array $channels,
        private readonly string $appUrl,
    ) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return $this->channels;
    }

    public function databaseType(User $notifiable): string
    {
        return $this->message->type->value;
    }

    /** @return array<string, mixed> */
    public function toDatabase(User $notifiable): array
    {
        return $this->message->toArray();
    }

    public function toBroadcast(User $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->message->toArray());
    }

    public function broadcastType(): string
    {
        return 'alert';
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage())
            ->title($this->message->title)
            ->body($this->message->body)
            ->icon('/icons/icon-192.png')
            ->badge('/icons/icon-192.png')
            ->lang('pt-BR')
            ->tag($this->message->reference)
            ->data(['url' => $this->message->path, 'type' => $this->message->type->value])
            ->options(['TTL' => 86400, 'urgency' => $this->message->prioritario ? 'high' : 'normal']);
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->message->title)
            ->greeting($this->message->type->label())
            ->line($this->message->title)
            ->line($this->message->body)
            ->action('Ver no Radar', $this->url($this->message->path))
            ->line('Você recebe este e-mail pelas suas preferências de notificação no Radar de Concursos.');
    }

    private function url(string $path): string
    {
        return rtrim($this->appUrl, '/') . $path;
    }
}
