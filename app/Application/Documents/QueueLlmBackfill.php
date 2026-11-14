<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Domain\Enums\DocumentType;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;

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
        $docs = Document::query()
            ->where('tipo', DocumentType::Edital->value)
            ->whereNull('llm_status')
            ->whereNotNull('path')
            ->whereIn('concurso_id', Concurso::query()->active()->where('has_a_confirmar', true)->select('id'))
            ->whereNotIn('id', ExtractionSuggestion::query()->whereNotNull('document_id')->whereIn('status', ['pending', 'applied'])->select('document_id'))
            ->orderByDesc('id')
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
}
