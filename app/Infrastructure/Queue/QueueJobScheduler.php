<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Application\Contracts\JobScheduler;
use App\Jobs\DispatchAlertsJob;
use App\Jobs\ExtractWithLlmJob;
use App\Jobs\ProcessDocumentsJob;
use App\Jobs\ReclassifyConcursosJob;
use App\Jobs\RunSourceJob;
use Illuminate\Contracts\Bus\Dispatcher;

final readonly class QueueJobScheduler implements JobScheduler
{
    public function __construct(
        private Dispatcher $bus,
        private bool $documentsEnabled = true,
    ) {}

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

    public function processPendingDocuments(): void
    {
        // Desligável (ex.: nos testes, para não baixar documentos a cada coleta simulada).
        if ($this->documentsEnabled) {
            $this->bus->dispatch(new ProcessDocumentsJob());
        }
    }

    public function extractWithLlm(int $documentId): void
    {
        $this->bus->dispatch(new ExtractWithLlmJob($documentId));
    }
}
