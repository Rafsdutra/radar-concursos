<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Contracts\LlmQueue;

/**
 * Põe na fila da IA os editais já processados de concursos ativos que continuam "a confirmar"
 * (salário/escolaridade desconhecidos) e ainda não passaram pela IA. Sem cargos lidos → vai o PDF.
 */
final readonly class QueueLlmBackfill
{
    public function __construct(private LlmQueue $queue) {}

    /** @return int documentos enfileirados */
    public function __invoke(int $limit = 100): int
    {
        $docs = $this->queue->backfillCandidates($limit);

        foreach ($docs as $doc) {
            $noText = trim((string) $doc->texto) === '';
            $hasCargos = $doc->concurso_id !== null && $this->queue->concursoHasCargos($doc->concurso_id);
            $doc->update([
                'llm_status' => 'queued',
                'llm_input' => ($noText || ! $hasCargos) ? LlmRequest::INPUT_PDF : LlmRequest::INPUT_TEXT,
            ]);
        }

        return count($docs);
    }
}
