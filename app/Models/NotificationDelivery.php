<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\DeliveryStatus;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de entrega com chave de idempotência única por (usuário, tipo, referência, canal).
 *
 * @property int $id
 * @property int $user_id
 * @property-read User $user (chave estrangeira obrigatória)
 * @property int|null $concurso_event_id
 * @property NotificationType $notification_type
 * @property NotificationChannel $channel
 * @property string $idempotency_key
 * @property DeliveryStatus $status
 * @property array<string, mixed>|null $payload
 * @property CarbonInterface|null $available_at
 * @property CarbonInterface|null $sent_at
 * @property string|null $error
 */
class NotificationDelivery extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id', 'concurso_event_id', 'notification_type', 'channel', 'idempotency_key',
        'status', 'payload', 'available_at', 'sent_at', 'error',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'notification_type' => NotificationType::class,
            'channel' => NotificationChannel::class,
            'status' => DeliveryStatus::class,
            'payload' => 'array',
            'available_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public static function keyFor(int $userId, NotificationType $type, string $reference, NotificationChannel $channel): string
    {
        return hash('sha256', implode('|', [$userId, $type->value, $reference, $channel->value]));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ConcursoEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(ConcursoEvent::class, 'concurso_event_id');
    }
}
