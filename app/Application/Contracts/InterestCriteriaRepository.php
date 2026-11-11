<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Filtering\FilterCriteria;

/** Porta: critérios globais de interesse (editáveis pelo admin). */
interface InterestCriteriaRepository
{
    public function get(): FilterCriteria;

    public function save(FilterCriteria $criteria): void;
}
