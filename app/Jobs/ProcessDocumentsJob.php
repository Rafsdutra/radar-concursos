<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Documents\ProcessPendingDocuments;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Editais/retificações pendentes: download educado, texto e leitura do quadro de cargos. */
class ProcessDocumentsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $uniqueFor = 1800;

    public function __construct()
    {
        $this->onQueue('documents');
        $this->afterCommit();
    }

    public function handle(ProcessPendingDocuments $process): void
    {
        $process();
    }
}
