<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Contracts\ConcursoSearch;
use App\Domain\Filtering\FilterCriteria;
use App\Models\User;

/** Quantos concursos atuais casam com um conjunto de critérios (prévia dos perfis). */
final readonly class CriteriaMatchCounter
{
    public function __construct(private ConcursoSearch $search) {}

    /** @return array{padrao: int, desconhecido: int} */
    public function __invoke(FilterCriteria $criteria, User $user): array
    {
        return [
            'padrao' => $this->search->build(['tab' => ConcursoSearch::TAB_PADRAO], $criteria, $user->id)->count(),
            'desconhecido' => $this->search->build(['tab' => ConcursoSearch::TAB_DESCONHECIDO], $criteria, $user->id)->count(),
        ];
    }
}
