<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Application\Contracts\ReviewQueueQuery;
use App\Models\Concurso;
use App\Models\ExtractionSuggestion;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Fila de revisão: concursos com extração incompleta ou de baixa confiança. Define os motivos da fila;
 * as consultas (ordem, contagens) ficam na porta ReviewQueueQuery.
 */
final readonly class ReviewQueue
{
    public const array REASONS = [
        'salario_desconhecido', 'formacao_desconhecida', 'escolaridade_desconhecida', 'cargos_nao_identificados', 'baixa_confianca',
    ];

    public function __construct(private ReviewQueueQuery $query) {}

    /** @return LengthAwarePaginator<int, Concurso> */
    public function list(?string $reason = null, bool $onlyWithSuggestion = false, int $perPage = 25): LengthAwarePaginator
    {
        return $this->query->paginate($reason, $onlyWithSuggestion, $perPage);
    }

    /** @return array<string, int> */
    public function countsByReason(): array
    {
        return $this->query->counts(self::REASONS);
    }

    /** Concurso para a tela de revisão: cargos, documentos (com trecho do texto) e fontes. */
    public function detail(Concurso $concurso): Concurso
    {
        return $this->query->detail($concurso);
    }

    /** @return list<ExtractionSuggestion> */
    public function suggestions(Concurso $concurso): array
    {
        return $this->query->pendingSuggestions($concurso->id);
    }
}
