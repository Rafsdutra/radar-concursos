<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DocumentType;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use Illuminate\Database\Eloquent\Builder;

/**
 * Põe na fila da IA os editais já processados de concursos ativos que continuam "a confirmar"
 * (salário/escolaridade desconhecidos) e ainda não passaram pela IA. Sem cargos lidos → vai o PDF.
 */
final readonly class QueueLlmBackfill
{
    /** @return int documentos enfileirados */
    public function __invoke(int $limit = 100): int
    {
        $placeholder = TextNormalizer::normalize(CargoSynchronizer::PLACEHOLDER);
        $docs = self::byPriority(Document::query())
            ->where('documents.tipo', DocumentType::Edital->value)
            ->whereNull('documents.llm_status')
            ->whereNotNull('documents.path')
            ->whereIn('documents.concurso_id', Concurso::query()->active()->where('has_a_confirmar', true)->select('id'))
            ->whereNotIn('documents.id', ExtractionSuggestion::query()->whereNotNull('document_id')->whereIn('status', ['pending', 'applied'])->select('document_id'))
            ->limit($limit)
            ->get();

        foreach ($docs as $doc) {
            $hasCargos = Concurso::query()->whereKey($doc->concurso_id)
                ->whereHas('cargos', fn($q) => $q->where('nome_normalizado', '!=', $placeholder))->exists();
            $noText = trim((string) $doc->texto) === '';
            $doc->update([
                'llm_status' => 'queued',
                'llm_input' => ($noText || ! $hasCargos) ? LlmRequest::INPUT_PDF : LlmRequest::INPUT_TEXT,
            ]);
        }

        return $docs->count();
    }

    /**
     * Ordem de interesse dos documentos (backfill e envio do lote): inscrições abertas com o prazo mais
     * curto primeiro, depois edital publicado, previstos e inscrições encerradas; provas já feitas por último.
     *
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    public static function byPriority(Builder $query): Builder
    {
        $priority = [
            ConcursoStatus::InscricoesAbertas->value => 0,
            ConcursoStatus::EditalPublicado->value => 1,
            ConcursoStatus::Previsto->value => 2,
            ConcursoStatus::Autorizado->value => 2,
            ConcursoStatus::BancaDefinida->value => 2,
            ConcursoStatus::InscricoesEncerradas->value => 3,
        ];
        $case = 'case concursos.status ' . implode(' ', array_map(static fn(int $p) => "when ? then {$p}", $priority)) . ' else 9 end';

        return $query->select('documents.*')
            ->leftJoin('concursos', 'concursos.id', '=', 'documents.concurso_id')
            ->orderByRaw($case, array_keys($priority))
            ->orderByRaw('concursos.inscricao_fim asc nulls last')
            ->orderBy('documents.id');
    }
}
