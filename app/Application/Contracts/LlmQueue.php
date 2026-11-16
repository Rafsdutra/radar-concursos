<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Models\Document;
use DateTimeInterface;

/**
 * Porta (lado de leitura): a fila de editais da IA (documents.llm_status) e as consultas de que o envio,
 * a coleta e o backfill precisam. A ordem de prioridade é decisão daqui: inscrições abertas com o prazo
 * mais curto primeiro, depois edital publicado, previstos e inscrições encerradas; provas já feitas por último.
 */
interface LlmQueue
{
    /** @return list<Document> próximos documentos na fila (llm_status = queued), por prioridade */
    public function nextToSubmit(int $limit): array;

    /**
     * Editais já baixados de concursos ativos que seguem "a confirmar" e ainda não passaram pela IA.
     *
     * @return list<Document> por prioridade
     */
    public function backfillCandidates(int $limit): array;

    /** @return list<string> lotes com documentos aguardando resultado */
    public function pendingBatchIds(): array;

    /** @return array<int, Document> documentos de um lote ainda aguardando resultado, por id */
    public function awaitingInBatch(string $batchId): array;

    public function queuedCount(): int;

    /** Documentos enviados desde o instante (limite diário: lote + chamadas na hora). */
    public function submittedSince(DateTimeInterface $since): int;

    /** Já existe sugestão pendente ou aplicada para o documento (não envia de novo). */
    public function hasActiveSuggestion(int $documentId): bool;

    /** O concurso tem cargos reais lidos (além do marcador "cargo não identificado"). */
    public function concursoHasCargos(int $concursoId): bool;
}
