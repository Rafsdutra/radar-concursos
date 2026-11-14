<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Contracts\BatchStructuredExtractor;
use App\Models\Document;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Busca os lotes enviados ao LLM: lote ainda rodando fica para a próxima vez; lote terminado vira
 * sugestões (com aplicação automática do que não conflita) e os documentos saem da fila.
 */
final readonly class CollectLlmBatches
{
    public function __construct(
        private BatchStructuredExtractor $batches,
        private RecordLlmExtraction $record,
        private BuildLlmRequest $build,
        private LoggerInterface $logger,
    ) {}

    /** @return array{batches: int, pending: int, done: int, failed: int} */
    public function __invoke(): array
    {
        $counts = ['batches' => 0, 'pending' => 0, 'done' => 0, 'failed' => 0];
        /** @var list<string> $batchIds */
        $batchIds = Document::query()->where('llm_status', 'submitted')->whereNotNull('llm_batch_id')
            ->distinct()->pluck('llm_batch_id')->all();

        foreach ($batchIds as $batchId) {
            $counts['batches']++;
            try {
                $items = $this->batches->collect($batchId);
            } catch (Throwable $e) {
                $this->logger->warning('llm.batch.collect_failed', ['batch' => $batchId, 'error' => $e->getMessage()]);
                $counts['pending']++;

                continue;
            }
            if ($items === null) {
                $counts['pending']++;

                continue;
            }

            $docs = Document::query()->where('llm_batch_id', $batchId)->where('llm_status', 'submitted')->get()->keyBy('id');
            foreach ($items as $item) {
                $doc = $docs->pull($item->documentId);
                if ($doc instanceof Document) {
                    $counts[$this->finish($doc, $item)]++;
                }
            }
            foreach ($docs as $missing) { // o lote terminou sem resultado para o documento
                $missing->update(['llm_status' => 'failed']);
                $counts['failed']++;
            }
        }

        return $counts;
    }

    /** @return 'done'|'failed' */
    private function finish(Document $doc, LlmBatchItem $item): string
    {
        if ($item->extraction === null) {
            $this->logger->warning('llm.batch.item_failed', ['document_id' => $doc->id, 'error' => $item->error]);
            $doc->update(['llm_status' => 'failed']);

            return 'failed';
        }

        try {
            $meta = ($this->build)($doc)?->meta() ?? ['input' => (string) $doc->llm_input];
            ($this->record)($doc, $item->extraction, [...$meta, 'input' => (string) $doc->llm_input, 'batch' => $doc->llm_batch_id]);
        } catch (Throwable $e) {
            $this->logger->warning('llm.record_failed', ['document_id' => $doc->id, 'error' => $e->getMessage()]);
            $doc->update(['llm_status' => 'failed']);

            return 'failed';
        }
        $doc->update(['llm_status' => 'done']);

        return 'done';
    }
}
