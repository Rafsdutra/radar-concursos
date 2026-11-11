<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\Notifications\NotificationSettingsData;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationFrequency;
use App\Domain\Enums\NotificationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateNotificationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array', 'max:100'],
            'preferences.*.type' => ['required', Rule::in(NotificationType::values())],
            'preferences.*.channel' => ['required', Rule::in(NotificationChannel::values())],
            'preferences.*.enabled' => ['required', 'boolean'],
            'preferences.*.frequency' => ['required', Rule::in(NotificationFrequency::values())],
            'quiet_hours_start' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_end'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_start'],
            'digest_time' => ['required', 'date_format:H:i'],
            'reminder_days' => ['present', 'array', 'max:5'],
            'reminder_days.*' => ['integer', 'min:0', 'max:30'],
        ];
    }

    public function toData(): NotificationSettingsData
    {
        /** @var list<array{type: string, channel: string, enabled: bool|string|int, frequency: string}> $prefs */
        $prefs = $this->validated('preferences');

        return new NotificationSettingsData(
            preferences: array_map(static fn(array $p) => [
                'type' => NotificationType::from($p['type']),
                'channel' => NotificationChannel::from($p['channel']),
                'enabled' => filter_var($p['enabled'], FILTER_VALIDATE_BOOLEAN),
                'frequency' => NotificationFrequency::from($p['frequency']),
            ], array_values($prefs)),
            quietHoursStart: $this->validated('quiet_hours_start'),
            quietHoursEnd: $this->validated('quiet_hours_end'),
            digestTime: (string) $this->validated('digest_time'),
            reminderDays: array_values(array_map('intval', (array) $this->validated('reminder_days', []))),
        );
    }
}
