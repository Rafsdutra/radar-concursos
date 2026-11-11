<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationFrequency;
use App\Domain\Enums\NotificationType;

/** Preferências de notificação do usuário (matriz tipo × canal + horários). */
final readonly class NotificationSettingsData
{
    /**
     * @param  list<array{type: NotificationType, channel: NotificationChannel, enabled: bool, frequency: NotificationFrequency}>  $preferences
     * @param  list<int>  $reminderDays
     */
    public function __construct(
        public array $preferences,
        public ?string $quietHoursStart,
        public ?string $quietHoursEnd,
        public string $digestTime,
        public array $reminderDays,
    ) {}
}
