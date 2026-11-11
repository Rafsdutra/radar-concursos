<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Models\Concurso;
use App\Models\ExtractionSuggestion;
use Illuminate\Pagination\LengthAwarePaginator;

/** Fila de revisão: concursos com extração incompleta ou de baixa confiança. */
final class ReviewQueue
{
    public const array REASONS = [
        'salario_desconhecido', 'formacao_desconhecida', 'escolaridade_desconhecida', 'cargos_nao_identificados', 'baixa_confianca',
    ];

    /** @return LengthAwarePaginator<int, Concurso> */
    public function list(?string $reason = null, bool $onlyWithSuggestion = false, int $perPage = 25): LengthAwarePaginator
    {
        return Concurso::query()
            ->where('needs_review', true)
            ->when($reason !== null, fn($q) => $q->whereJsonContains('review_reasons', $reason))
            ->when($onlyWithSuggestion, fn($q) => $q->whereExists(fn($s) => $s->selectRaw('1')->from('extraction_suggestions')
                ->whereColumn('extraction_suggestions.concurso_id', 'concursos.id')->where('extraction_suggestions.status', 'pending')))
            ->with(['orgao:id,nome'])
            ->withCount(['cargos'])
            // Compatíveis e áreas prioritárias primeiro: são os que mais importam corrigir.
            ->orderByDesc('has_a_confirmar')
            ->orderByRaw('(has_ti or has_tec_enfermagem) desc')
            ->orderByDesc('first_seen_at')
            ->paginate($perPage);
    }

    /** @return array<string, int> */
    public function countsByReason(): array
    {
        $counts = ['total' => Concurso::query()->where('needs_review', true)->count()];
        foreach (self::REASONS as $r) {
            $counts[$r] = Concurso::query()->where('needs_review', true)->whereJsonContains('review_reasons', $r)->count();
        }
        $counts['com_sugestao'] = ExtractionSuggestion::query()->where('status', 'pending')->distinct()->count('concurso_id');

        return $counts;
    }

    /** Concurso para a tela de revisão: cargos, documentos (com trecho do texto) e sugestões pendentes. */
    public function detail(Concurso $concurso): Concurso
    {
        return $concurso->load([
            'orgao', 'municipio', 'banca', 'cargos' => fn($q) => $q->orderBy('nome'),
            'documents', 'concursoSources.source:id,nome',
        ]);
    }

    /** @return list<ExtractionSuggestion> */
    public function suggestions(Concurso $concurso): array
    {
        return ExtractionSuggestion::query()->where('concurso_id', $concurso->id)->where('status', 'pending')
            ->latest()->get()->all();
    }
}
