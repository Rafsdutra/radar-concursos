<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Models\Concurso;
use App\Models\ExtractionSuggestion;
use Illuminate\Pagination\LengthAwarePaginator;

/** Porta (lado de leitura): consultas da fila de revisão do admin. */
interface ReviewQueueQuery
{
    /**
     * Concursos na fila, os mais importantes primeiro (compatíveis e áreas prioritárias, depois os mais novos).
     *
     * @return LengthAwarePaginator<int, Concurso>
     */
    public function paginate(?string $reason, bool $onlyWithSuggestion, int $perPage): LengthAwarePaginator;

    /**
     * Total na fila, total por motivo e concursos com sugestão da IA pendente.
     *
     * @param  list<string>  $reasons
     * @return array<string, int> chaves: total, cada motivo e com_sugestao
     */
    public function counts(array $reasons): array;

    /** O concurso com o que a tela de revisão mostra: cargos, documentos e fontes. */
    public function detail(Concurso $concurso): Concurso;

    /** @return list<ExtractionSuggestion> sugestões pendentes, da mais nova para a mais antiga */
    public function pendingSuggestions(int $concursoId): array;
}
