<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Notifications\AlertMessage;
use App\Domain\Enums\NotificationChannel;
use App\Models\User;

/**
 * Porta: entrega efetiva de alertas (implementada com Laravel Notifications).
 * Lança exceção se o canal falhar; quem chama registra a falha.
 */
interface AlertSender
{
    public function send(User $user, AlertMessage $message, NotificationChannel $channel): void;

    /** @param  list<AlertMessage>  $messages */
    public function sendDigest(User $user, array $messages): void;

    /** O usuário tem ao menos um dispositivo com push registrado? */
    public function hasPushTarget(User $user): bool;
}
