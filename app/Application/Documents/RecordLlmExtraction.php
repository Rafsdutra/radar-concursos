<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\ProcessCollectedConcurso;
use App\Application\Contracts\TransactionRunner;
use App\Domain\Enums\DataAuthority;
use App\Models\Cargo;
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
            $rec = $this->apply($concurso, $result->payload, $doc->url, $doc->texto);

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
                'renamed' => count($rec->renames), 'removed' => count($rec->removals),
                'input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens,
            ]);

            return $suggestion;
        });
    }

    /**
     * Refaz a conciliação de uma sugestão pendente com o resultado do LLM já guardado (sem nova chamada
     * à API): útil depois de melhorar as regras de leitura ou de conciliação.
     */
    public function reapply(ExtractionSuggestion $suggestion): ExtractionSuggestion
    {
        return $this->tx->run(function () use ($suggestion): ExtractionSuggestion {
            $concurso = Concurso::query()->with(['orgao', 'municipio', 'cargos'])->findOrFail($suggestion->concurso_id);
            $payload = $suggestion->payload;
            unset($payload['_meta']);
            $doc = $suggestion->document_id === null ? null : Document::query()->find($suggestion->document_id, ['id', 'url', 'texto']);
            $rec = $this->apply($concurso, $payload, $doc->url ?? '', $doc?->texto);

            $suggestion->update([
                'auto_applied' => $suggestion->auto_applied || $rec->fills !== null,
                'conflicts' => $rec->hasConflicts() ? $rec->conflicts : null,
                'status' => $rec->hasConflicts() ? 'pending' : 'applied',
            ]);
            $this->logger->info('llm.suggestion.reapplied', [
                'suggestion_id' => $suggestion->id, 'concurso_id' => $concurso->id,
                'filled' => $rec->filled, 'agreed' => $rec->agreed, 'conflicts' => count($rec->conflicts),
                'renamed' => count($rec->renames), 'removed' => count($rec->removals),
            ]);

            return $suggestion;
        });
    }

    /** @param  array<string, mixed>  $payload */
    private function apply(Concurso $concurso, array $payload, string $url, ?string $text): Reconciliation
    {
        $rec = ($this->reconcile)($concurso, $payload, $url, $text);

        // Nome quebrado pela leitura do PDF → nome do edital; cargo lido por engano sai.
        foreach ($rec->renames as $cargoId => $nome) {
            Cargo::query()->whereKey($cargoId)->first()?->update(['nome' => $nome]);
        }
        if ($rec->removals !== []) {
            Cargo::query()->whereKey($rec->removals)->delete();
        }
        $concurso->load('cargos');

        if ($rec->fills !== null) {
            $this->processor->process($rec->fills, ProcessDocument::source(), authority: DataAuthority::Edital, target: $concurso);
        }

        return $rec;
    }
}
