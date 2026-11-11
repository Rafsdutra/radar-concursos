<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Exceptions\NotFound;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Psr\Clock\ClockInterface;

/** Central de notificações do usuário (sininho): lista, marcar como lida. */
final readonly class NotificationCenter
{
    public function __construct(private ClockInterface $clock) {}

    /** @return LengthAwarePaginator<int, DatabaseNotification> */
    public function list(User $user, bool $onlyUnread = false, int $perPage = 20): LengthAwarePaginator
    {
        $query = $user->notifications()->latest();
        if ($onlyUnread) {
            $query->whereNull('read_at');
        }

        return $query->paginate($perPage);
    }

    /** Marca como lida e devolve o caminho interno do alerta (para onde o usuário vai). */
    public function markRead(User $user, string $id): string
    {
        /** @var DatabaseNotification|null $notification */
        $notification = $user->notifications()->whereKey($id)->first();
        if ($notification === null) {
            throw new NotFound('Notificação não encontrada.');
        }
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => CarbonImmutable::instance($this->clock->now())])->save();
        }

        $path = (string) ($notification->data['path'] ?? '');

        // Só caminhos internos (evita redirecionamento aberto).
        return str_starts_with($path, '/') && ! str_starts_with($path, '//') ? $path : '/notificacoes';
    }

    public function markAllRead(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => CarbonImmutable::instance($this->clock->now())]);
    }
}
