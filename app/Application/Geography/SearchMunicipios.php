<?php

declare(strict_types=1);

namespace App\Application\Geography;

use App\Application\Contracts\Geography;

/** Autocomplete de municípios (só UFs com municípios semeados). */
final readonly class SearchMunicipios
{
    private const int LIMIT = 15;

    public function __construct(private Geography $geography) {}

    /**
     * @param  list<string>  $ufs
     * @return list<MunicipioRef>
     */
    public function __invoke(string $term, array $ufs = []): array
    {
        return $this->geography->searchMunicipios($term, $ufs, self::LIMIT);
    }
}
