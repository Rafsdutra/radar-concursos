<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Models\Source;

/** Fonte com o que o painel precisa saber além das colunas: adapter existe? está saudável? */
final readonly class SourceOverview
{
    public function __construct(
        public Source $source,
        public bool $implemented,
        public bool $healthy,
        public int $concursosCount,
    ) {}
}
