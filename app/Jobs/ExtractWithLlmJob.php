<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Documents\ExtractWithLlm;
use App\Models\Document;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Extração via LLM das lacunas de um edital (vira sugestão na fila de revisão). */
class ExtractWithLlmJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly int $documentId)
    {
        $this->onQueue('documents');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->documentId;
    }

    public function handle(ExtractWithLlm $extract): void
    {
        $doc = Document::query()->find($this->documentId);
        if ($doc !== null) {
            $extract($doc);
        }
    }
}
