<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Bancas;

final readonly class BancaCandidate
{
    /** @param  list<string>  $aliases */
    public function __construct(
        public int $id,
        public string $nome,
        public ?string $sigla = null,
        public ?string $site = null,
        public array $aliases = [],
    ) {}
}
