<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Notifications\AlertMessage;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Resumo diário por e-mail com todos os alertas acumulados desde o último resumo. */
final class DigestNotification extends Notification
{
    /** @param  list<AlertMessage>  $messages */
    public function __construct(
        public readonly array $messages,
        private readonly string $appUrl,
    ) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $count = count($this->messages);
        $mail = (new MailMessage())
            ->subject($count === 1 ? 'Radar de Concursos: 1 novidade' : "Radar de Concursos: {$count} novidades")
            ->greeting('Seu resumo diário');

        foreach ($this->messages as $m) {
            $url = rtrim($this->appUrl, '/') . $m->path;
            $mail->line("**[{$m->title}]({$url})**  \n{$m->body}");
        }

        return $mail
            ->action('Abrir o Radar', rtrim($this->appUrl, '/') . '/notificacoes')
            ->line('Você pode mudar a frequência dos e-mails nas preferências de notificação.');
    }
}
