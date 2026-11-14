<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\ProcessCollectedConcurso;
use App\Application\Contracts\TransactionRunner;
use App\Domain\Enums\DataAuthority;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use Psr\Log\LoggerInterface;

/**
 * Registra a extração do LLM de um documento: aplica sozinho o que não conflita com a leitura por
 * regras (com autoridade de "edital") e só deixa na fila de revisão quando há divergência.
 * A sugestão completa fica guardada; "Aplicar" na revisão aplica tudo, inclusive os conflitos.
 */
final readonly class RecordLlmExtraction
{
    public function __construct(
        private ReconcileExtraction $reconcile,
        private ProcessCollectedConcurso $processor,
        private TransactionRunner $tx,
        private LoggerInterface $logger,
    ) {}

    /** @param  array<string, mixed>  $meta */
    public function __invoke(Document $doc, LlmExtraction $result, array $meta): ExtractionSuggestion
    {
        return $this->tx->run(function () use ($doc, $result, $meta): ExtractionSuggestion {
            $concurso = Concurso::query()->with(['orgao', 'municipio', 'cargos'])->findOrFail($doc->concurso_id);
            $rec = ($this->reconcile)($concurso, $result->payload, $doc->url);

            if ($rec->fills !== null) {
                $this->processor->process($rec->fills, ProcessDocument::source(), authority: DataAuthority::Edital, target: $concurso);
            }

            $suggestion = ExtractionSuggestion::query()->create([
                'concurso_id' => $concurso->id,
                'document_id' => $doc->id,
                'provider' => $result->provider,
                'model' => $result->model,
                'payload' => [...$result->payload, '_meta' => $meta],
                'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens,
                'auto_applied' => $rec->fills !== null,
                'conflicts' => $rec->hasConflicts() ? $rec->conflicts : null,
                'status' => $rec->hasConflicts() ? 'pending' : 'applied',
            ]);

            $this->logger->info('llm.suggestion', [
                'document_id' => $doc->id, 'concurso_id' => $concurso->id, 'suggestion_id' => $suggestion->id,
                'filled' => $rec->filled, 'agreed' => $rec->agreed, 'conflicts' => count($rec->conflicts),
                'input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens,
            ]);

            return $suggestion;
        });
    }
}
