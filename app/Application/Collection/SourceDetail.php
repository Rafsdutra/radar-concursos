<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Models\SourceRun;
use Illuminate\Support\Collection;

final readonly class SourceDetail
{
    /**
     * @param  Collection<int, SourceRun>  $runs  execuções mais recentes primeiro
     * @param  array<string, int>  $cobertura  quantidade de itens por chave de cobertura
     */
    public function __construct(
        public SourceOverview $overview,
        public Collection $runs,
        public array $cobertura,
    ) {}
}
