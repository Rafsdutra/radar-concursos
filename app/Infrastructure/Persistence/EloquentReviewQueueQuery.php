<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\ReviewQueueQuery;
use App\Models\Concurso;
use App\Models\ExtractionSuggestion;
use Illuminate\Pagination\LengthAwarePaginator;

/** Fila de revisão em SQL (Postgres: review_reasons é jsonb). */
final class EloquentReviewQueueQuery implements ReviewQueueQuery
{
    public function paginate(?string $reason, bool $onlyWithSuggestion, int $perPage): LengthAwarePaginator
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

    public function counts(array $reasons): array
    {
        // Uma consulta só: count(*) filter (...) por motivo, em vez de uma contagem por motivo.
        $selects = ['count(*) as total'];
        $bindings = [];
        foreach ($reasons as $i => $reason) {
            $selects[] = "count(*) filter (where review_reasons @> ?::jsonb) as r{$i}";
            $bindings[] = json_encode([$reason], JSON_THROW_ON_ERROR);
        }
        $row = (array) Concurso::query()->toBase()->where('needs_review', true)
            ->selectRaw(implode(', ', $selects), $bindings)->first();

        $counts = ['total' => (int) ($row['total'] ?? 0)];
        foreach ($reasons as $i => $reason) {
            $counts[$reason] = (int) ($row["r{$i}"] ?? 0);
        }
        $counts['com_sugestao'] = ExtractionSuggestion::query()->where('status', 'pending')->distinct()->count('concurso_id');

        return $counts;
    }

    public function detail(Concurso $concurso): Concurso
    {
        return $concurso->load([
            'orgao', 'municipio', 'banca', 'cargos' => fn($q) => $q->orderBy('nome'),
            'documents', 'concursoSources.source:id,nome',
        ]);
    }

    public function pendingSuggestions(int $concursoId): array
    {
        return array_values(ExtractionSuggestion::query()->where('concurso_id', $concursoId)->where('status', 'pending')
            ->latest()->get()->all());
    }
}
