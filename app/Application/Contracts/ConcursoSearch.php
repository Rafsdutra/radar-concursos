<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Filtering\FilterCriteria;
use App\Models\Concurso;
use Illuminate\Database\Eloquent\Builder;

/**
 * Porta (lado de leitura): consulta de concursos com o filtro de interesse aplicado por cargo.
 *
 * Abas: "padrao" (todos os critérios atendidos), "desconhecido" (a confirmar: salário ou
 * formação não identificados) e "todos" (sem o filtro de interesse).
 */
interface ConcursoSearch
{
    public const string TAB_PADRAO = 'padrao';

    public const string TAB_DESCONHECIDO = 'desconhecido';

    public const string TAB_TODOS = 'todos';

    /**
     * @param  array<string, mixed>  $filters  filtros validados da listagem
     * @return Builder<Concurso>
     */
    public function build(array $filters, FilterCriteria $criteria, ?int $userId = null): Builder;

    /**
     * Contagem por UF (chave '' = concursos nacionais, sem UF).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function countByUf(array $filters, FilterCriteria $criteria, ?int $userId = null): array;
}
