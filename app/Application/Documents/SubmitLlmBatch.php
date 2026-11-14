<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Contracts\BatchStructuredExtractor;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Envia os documentos na fila do LLM (llm_status = queued) num lote da Message Batches API,
 * respeitando o limite diário de documentos e um teto de bytes de PDF por lote.
 * Falha no envio: os documentos continuam na fila para a próxima rodada.
 */
final readonly class SubmitLlmBatch
{
    /** PDFs vão em base64 (+33%); o lote inteiro aceita até 256 MB. */
    public const int MAX_PDF_BYTES_PER_BATCH = 120 * 1024 * 1024;

    public function __construct(
        private BatchStructuredExtractor $batches,
        private BuildLlmRequest $build,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private bool $enabled = false,
        private int $dailyLimit = 50,
        private int $batchSize = 20,
    ) {}

    /** @return array{status: string, submitted: int, batch: string|null} status: disabled | limit | empty | submitted | failed */
    public function __invoke(): array
    {
        if (! $this->enabled) {
            return ['status' => 'disabled', 'submitted' => 0, 'batch' => null];
        }
        $now = CarbonImmutable::instance($this->clock->now());
        $remaining = $this->dailyLimit - Document::query()->where('llm_submitted_at', '>=', $now->startOfDay())->count();
        if ($remaining <= 0) {
            return ['status' => 'limit', 'submitted' => 0, 'batch' => null];
        }

        $requests = [];
        $docs = [];
        $pdfBytes = 0;
        $queued = QueueLlmBackfill::byPriority(Document::query())->where('documents.llm_status', 'queued')
            ->limit(min($remaining, $this->batchSize))->get();
        foreach ($queued as $doc) {
            if (ExtractionSuggestion::query()->where('document_id', $doc->id)->whereIn('status', ['pending', 'applied'])->exists()) {
                $doc->update(['llm_status' => 'done']);

                continue;
            }
            $request = ($this->build)($doc);
            if ($request === null) {
                $doc->update(['llm_status' => 'failed']);
                $this->logger->warning('llm.unbuildable', ['document_id' => $doc->id]);

                continue;
            }
            if ($request->isPdf()) {
                if ($pdfBytes + (int) $doc->size_bytes > self::MAX_PDF_BYTES_PER_BATCH && $requests !== []) {
                    break; // fica para o próximo lote
                }
                $pdfBytes += (int) $doc->size_bytes;
            }
            $requests[] = $request;
            $docs[$doc->id] = $doc;
        }
        if ($requests === []) {
            return ['status' => 'empty', 'submitted' => 0, 'batch' => null];
        }

        try {
            $batchId = $this->batches->submit($requests);
        } catch (Throwable $e) {
            $this->logger->warning('llm.batch.submit_failed', ['documents' => array_keys($docs), 'error' => $e->getMessage()]);

            return ['status' => 'failed', 'submitted' => 0, 'batch' => null];
        }

        foreach ($requests as $request) {
            $docs[$request->documentId]->update([
                'llm_status' => 'submitted',
                'llm_input' => $request->input,
                'llm_batch_id' => $batchId,
                'llm_submitted_at' => $now,
            ]);
        }
        $this->logger->info('llm.batch.submitted', ['batch' => $batchId, 'documents' => count($requests), 'pdf_bytes' => $pdfBytes]);

        return ['status' => 'submitted', 'submitted' => count($requests), 'batch' => $batchId];
    }
}
