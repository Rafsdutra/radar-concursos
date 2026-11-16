<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Contracts\LlmQueue;
use App\Application\Contracts\LlmSwitch;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/** Painel do admin: estado da IA (configurada, ligada, fila e uso do dia) e o interruptor. */
final readonly class LlmControl
{
    public function __construct(
        private LlmSwitch $switch,
        private LlmQueue $queue,
        private ClockInterface $clock,
        private int $dailyLimit = 50,
    ) {}

    /** @return array{available: bool, on: bool, queued: int, submitted_today: int, daily_limit: int} */
    public function status(): array
    {
        return [
            'available' => $this->switch->available(),
            'on' => $this->switch->isOn(),
            'queued' => $this->queue->queuedCount(),
            'submitted_today' => $this->queue->submittedSince(CarbonImmutable::instance($this->clock->now())->startOfDay()),
            'daily_limit' => $this->dailyLimit,
        ];
    }

    public function set(bool $on): void
    {
        $this->switch->set($on);
    }
}
