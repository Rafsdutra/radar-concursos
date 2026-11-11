<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Fonte saudável: ativa, sem falhas seguidas e (nunca rodou ainda | último sucesso há menos
 * de N horas).
 */
final readonly class SourceHealthEvaluator
{
    public function __construct(
        private ClockInterface $clock,
        private int $maxHoursWithoutSuccess = 24,
    ) {}

    public function isHealthy(Source $source): bool
    {
        if (! $source->ativa || $source->consecutive_failures !== 0) {
            return false;
        }
        if ($source->last_run_at === null) {
            return true;
        }

        $hours = $source->last_success_at?->diffInHours(CarbonImmutable::instance($this->clock->now()));

        return $hours !== null && $hours < $this->maxHoursWithoutSuccess;
    }
}
