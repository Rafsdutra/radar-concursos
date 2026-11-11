<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Contracts\TransactionRunner;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationFrequency;
use App\Domain\Enums\NotificationType;
use App\Models\NotificationPreference;
use App\Models\User;

/** Leitura e gravação das preferências de notificação. */
final readonly class NotificationSettings
{
    public function __construct(private TransactionRunner $transactions) {}

    /** @return list<NotificationType> tipos que o usuário pode configurar */
    public function typesFor(User $user): array
    {
        return array_values(array_filter(NotificationType::cases(), static fn(NotificationType $t) => ! $t->adminOnly() || $user->isAdmin()));
    }

    /**
     * @return array{
     *     preferences: list<array{type: string, label: string, channels: array<string, array{enabled: bool, frequency: string}>}>,
     *     quiet_hours_start: string|null, quiet_hours_end: string|null, digest_time: string,
     *     reminder_days: list<int>, push_devices: int
     * }
     */
    public function get(User $user): array
    {
        $prefs = NotificationPreference::query()->where('user_id', $user->id)->get()
            ->keyBy(fn(NotificationPreference $p) => $p->notification_type->value . '|' . $p->channel->value);

        $rows = [];
        foreach ($this->typesFor($user) as $type) {
            $channels = [];
            foreach (NotificationChannel::cases() as $channel) {
                /** @var NotificationPreference|null $p */
                $p = $prefs->get($type->value . '|' . $channel->value);
                $channels[$channel->value] = [
                    'enabled' => $p !== null && $p->enabled,
                    'frequency' => ($p === null ? NotificationFrequency::Imediato : $p->frequency)->value,
                ];
            }
            $rows[] = ['type' => $type->value, 'label' => $type->label(), 'channels' => $channels];
        }

        return [
            'preferences' => $rows,
            'quiet_hours_start' => self::hhmm($user->quiet_hours_start),
            'quiet_hours_end' => self::hhmm($user->quiet_hours_end),
            'digest_time' => self::hhmm($user->digest_time) ?? '07:00',
            'reminder_days' => array_values(array_map('intval', $user->reminderDays())),
            'push_devices' => $user->pushSubscriptions()->count(),
        ];
    }

    public function update(User $user, NotificationSettingsData $data): void
    {
        $allowed = array_map(static fn(NotificationType $t) => $t->value, $this->typesFor($user));

        $this->transactions->run(function () use ($user, $data, $allowed): void {
            foreach ($data->preferences as $p) {
                if (! in_array($p['type']->value, $allowed, true)) {
                    continue;
                }
                NotificationPreference::query()->updateOrCreate(
                    ['user_id' => $user->id, 'notification_type' => $p['type']->value, 'channel' => $p['channel']->value],
                    [
                        'enabled' => $p['enabled'],
                        // Resumo diário só existe para e-mail.
                        'frequency' => $p['channel'] === NotificationChannel::Mail ? $p['frequency'] : NotificationFrequency::Imediato,
                    ],
                );
            }

            $days = array_values(array_unique($data->reminderDays));
            rsort($days);
            $user->forceFill([
                'quiet_hours_start' => $data->quietHoursStart,
                'quiet_hours_end' => $data->quietHoursEnd,
                'digest_time' => $data->digestTime,
                'deadline_reminder_days' => $days,
            ])->save();
        });
    }

    private static function hhmm(?string $time): ?string
    {
        return $time === null || $time === '' ? null : substr($time, 0, 5);
    }
}
