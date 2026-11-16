<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Application\Contracts\LlmQueue;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DocumentType;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/** Fila da IA em SQL (Postgres): prioridade por status do concurso e prazo das inscrições. */
final class EloquentLlmQueue implements LlmQueue
{
    /** Status do concurso → prioridade (menor sai antes); os demais (provas feitas etc.) vão por último. */
    private const array PRIORITY = [
        ConcursoStatus::InscricoesAbertas->value => 0,
        ConcursoStatus::EditalPublicado->value => 1,
        ConcursoStatus::Previsto->value => 2,
        ConcursoStatus::Autorizado->value => 2,
        ConcursoStatus::BancaDefinida->value => 2,
        ConcursoStatus::InscricoesEncerradas->value => 3,
    ];

    private const array ACTIVE_SUGGESTION = ['pending', 'applied'];

    public function nextToSubmit(int $limit): array
    {
        return array_values($this->byPriority()
            ->where('documents.llm_status', 'queued')
            ->limit($limit)->get()->all());
    }

    public function backfillCandidates(int $limit): array
    {
        return array_values($this->byPriority()
            ->where('documents.tipo', DocumentType::Edital->value)
            ->whereNull('documents.llm_status')
            ->whereNotNull('documents.path')
            ->whereIn('documents.concurso_id', Concurso::query()->active()->where('has_a_confirmar', true)->select('id'))
            ->whereNotIn('documents.id', ExtractionSuggestion::query()->whereNotNull('document_id')
                ->whereIn('status', self::ACTIVE_SUGGESTION)->select('document_id'))
            ->limit($limit)->get()->all());
    }

    public function pendingBatchIds(): array
    {
        /** @var list<string> */
        return Document::query()->where('llm_status', 'submitted')->whereNotNull('llm_batch_id')
            ->distinct()->pluck('llm_batch_id')->all();
    }

    public function awaitingInBatch(string $batchId): array
    {
        return Document::query()->where('llm_batch_id', $batchId)->where('llm_status', 'submitted')
            ->get()->keyBy('id')->all();
    }

    public function queuedCount(): int
    {
        return Document::query()->where('llm_status', 'queued')->count();
    }

    public function submittedSince(DateTimeInterface $since): int
    {
        return Document::query()->where('llm_submitted_at', '>=', $since)->count();
    }

    public function hasActiveSuggestion(int $documentId): bool
    {
        return ExtractionSuggestion::query()->where('document_id', $documentId)
            ->whereIn('status', self::ACTIVE_SUGGESTION)->exists();
    }

    public function concursoHasCargos(int $concursoId): bool
    {
        $placeholder = TextNormalizer::normalize(CargoSynchronizer::PLACEHOLDER);

        return Concurso::query()->whereKey($concursoId)
            ->whereHas('cargos', fn($q) => $q->where('nome_normalizado', '!=', $placeholder))->exists();
    }

    /** @return Builder<Document> */
    private function byPriority(): Builder
    {
        $case = 'case concursos.status '
            . implode(' ', array_map(static fn(int $p) => "when ? then {$p}", self::PRIORITY))
            . ' else 9 end';

        return Document::query()->select('documents.*')
            ->leftJoin('concursos', 'concursos.id', '=', 'documents.concurso_id')
            ->orderByRaw($case, array_keys(self::PRIORITY))
            ->orderByRaw('concursos.inscricao_fim asc nulls last')
            ->orderBy('documents.id');
    }
}
