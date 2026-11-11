<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Domain\Enums\DeliveryStatus;
use App\Models\NotificationDelivery;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/** Envia os pushes que estavam adiados pelo horário de silêncio e cujo silêncio já acabou. */
final readonly class FlushDeferredAlerts
{
    public function __construct(
        private DeliverAlert $deliver,
        private ClockInterface $clock,
    ) {}

    public function __invoke(): int
    {
        $now = CarbonImmutable::instance($this->clock->now());
        $sent = 0;

        NotificationDelivery::query()
            ->where('status', DeliveryStatus::Deferred->value)
            ->where('available_at', '<=', $now)
            ->with('user')
            ->orderBy('id')
            ->limit(500)
            ->get()
            ->each(function (NotificationDelivery $d) use (&$sent): void {
                $sent += $this->deliver->sendPending($d) ? 1 : 0;
            });

        return $sent;
    }
}
