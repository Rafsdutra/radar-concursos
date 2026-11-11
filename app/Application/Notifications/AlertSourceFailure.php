<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Domain\Enums\NotificationType;
use App\Domain\Enums\SourceRunStatus;
use App\Domain\Enums\UserRole;
use App\Models\Source;
use App\Models\SourceRun;
use App\Models\User;

/**
 * Avisa os admins quando uma fonte começa a falhar (primeira falha da sequência) ou é
 * desativada (robots.txt / anti-bot). Falhas seguidas não repetem o alerta.
 */
final readonly class AlertSourceFailure
{
    public function __construct(private DeliverAlert $deliver) {}

    public function __invoke(Source $source, SourceRun $run, ?string $disableReason = null): void
    {
        $disabled = $disableReason !== null;
        $firstFailure = $run->status === SourceRunStatus::Failed && $source->consecutive_failures === 1;
        if (! $disabled && ! $firstFailure) {
            return;
        }

        $message = new AlertMessage(
            type: NotificationType::FalhaFonte,
            reference: "fonte:{$source->id}:run:{$run->id}",
            title: $disabled ? "Fonte desativada: {$source->nome}" : "Fonte com falha: {$source->nome}",
            body: mb_substr($disableReason ?? ($source->last_error ?? 'A última execução falhou.'), 0, 300),
            path: "/admin/sources/{$source->id}",
        );

        foreach (User::query()->where('role', UserRole::Admin->value)->get() as $admin) {
            ($this->deliver)($admin, $message);
        }
    }
}
