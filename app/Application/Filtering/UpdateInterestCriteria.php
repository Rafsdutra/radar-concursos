<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Contracts\InterestCriteriaRepository;
use App\Application\Contracts\JobScheduler;
use App\Domain\Filtering\FilterCriteria;

/** Caso de uso: o admin altera os critérios globais; todos os concursos são reclassificados em fila. */
final readonly class UpdateInterestCriteria
{
    public function __construct(
        private InterestCriteriaRepository $criteria,
        private JobScheduler $jobs,
    ) {}

    public function __invoke(FilterCriteria $criteria): void
    {
        $this->criteria->save($criteria);
        $this->jobs->reclassifyAll();
    }
}
