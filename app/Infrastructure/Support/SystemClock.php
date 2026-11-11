<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/** Relógio PSR-20 do sistema (respeita Carbon::setTestNow / travel() nos testes). */
final class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return CarbonImmutable::now();
    }
}
