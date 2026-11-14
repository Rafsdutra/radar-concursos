<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Contracts\StructuredExtractor;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Extração via LLM de um documento, na hora (comando `documents:llm`; o fluxo normal usa o lote,
 * pela metade do preço). O resultado passa pela mesma reconciliação: o que não conflita com a leitura
 * por regras é aplicado; divergências ficam na fila de revisão. Conta no mesmo limite diário do lote.
 */
final readonly class ExtractWithLlm
{
    public function __construct(
        private StructuredExtractor $extractor,
        private BuildLlmRequest $build,
        private RecordLlmExtraction $record,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private bool $enabled = false,
        private int $dailyLimit = 50,
    ) {}

    /** @return string created | disabled | limit | skipped | failed */
    public function __invoke(Document $doc): string
    {
        if (! $this->enabled) {
            return 'disabled';
        }
        if (ExtractionSuggestion::query()->where('document_id', $doc->id)->whereIn('status', ['pending', 'applied'])->exists()) {
            return 'skipped';
        }
        $request = ($this->build)($doc);
        if ($request === null) {
            return 'skipped';
        }
        $now = CarbonImmutable::instance($this->clock->now());
        if (Document::query()->where('llm_submitted_at', '>=', $now->startOfDay())->count() >= $this->dailyLimit) {
            $this->logger->warning('llm.daily_limit', ['document_id' => $doc->id, 'limit' => $this->dailyLimit]);

            return 'limit';
        }
        $doc->update(['llm_status' => 'submitted', 'llm_input' => $request->input, 'llm_batch_id' => null, 'llm_submitted_at' => $now]);

        try {
            $result = $this->extractor->extract($request);
        } catch (Throwable $e) {
            $this->logger->warning('llm.failed', ['document_id' => $doc->id, 'error' => $e->getMessage()]);
            $doc->update(['llm_status' => 'failed']);

            return 'failed';
        }
        if ($result === null) {
            $doc->update(['llm_status' => 'failed']);

            return 'failed';
        }

        ($this->record)($doc, $result, $request->meta());
        $doc->update(['llm_status' => 'done']);

        return 'created';
    }
}
