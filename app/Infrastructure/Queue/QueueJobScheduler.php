<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Application\Contracts\JobScheduler;
use App\Jobs\DispatchAlertsJob;
use App\Jobs\ReclassifyConcursosJob;
use App\Jobs\RunSourceJob;
use Illuminate\Contracts\Bus\Dispatcher;

final readonly class QueueJobScheduler implements JobScheduler
{
    public function __construct(private Dispatcher $bus) {}

    public function runSource(int $sourceId, string $trigger, array $options = []): void
    {
        $this->bus->dispatch(new RunSourceJob($sourceId, $trigger, $options));
    }

    public function reclassifyAll(): void
    {
        $this->bus->dispatch(new ReclassifyConcursosJob());
    }

    public function dispatchAlerts(): void
    {
        $this->bus->dispatch(new DispatchAlertsJob());
    }
}
