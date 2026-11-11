<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use App\Application\Contracts\Mutex;
use Illuminate\Contracts\Cache\LockProvider;

/** Trava distribuída com os locks do cache do Laravel (Redis em produção). */
final readonly class CacheMutex implements Mutex
{
    public function __construct(private LockProvider $locks) {}

    public function tryRun(string $key, int $ttlSeconds, callable $callback): mixed
    {
        $lock = $this->locks->lock($key, $ttlSeconds);
        if (! $lock->get()) {
            return null;
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}
