<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Contracts\Geography;
use App\Application\Contracts\InterestCriteriaRepository;
use App\Application\Geography\MunicipioRef;
use App\Domain\Filtering\FilterCriteria;

/** Critérios globais de interesse para edição (com os rótulos dos municípios escolhidos). */
final readonly class GetInterestCriteria
{
    public function __construct(
        private InterestCriteriaRepository $criteria,
        private Geography $geography,
    ) {}

    /** @return array{criteria: FilterCriteria, municipios: list<MunicipioRef>} */
    public function __invoke(): array
    {
        $criteria = $this->criteria->get();

        return ['criteria' => $criteria, 'municipios' => $this->geography->municipiosByIds($criteria->municipios)];
    }
}
