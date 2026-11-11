<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationFrequency;
use App\Domain\Enums\NotificationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property NotificationType $notification_type
 * @property NotificationChannel $channel
 * @property bool $enabled
 * @property NotificationFrequency $frequency
 */
class NotificationPreference extends Model
{
    /** @var list<string> */
    protected $fillable = ['user_id', 'notification_type', 'channel', 'enabled', 'frequency'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'notification_type' => NotificationType::class,
            'channel' => NotificationChannel::class,
            'enabled' => 'boolean',
            'frequency' => NotificationFrequency::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
