<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Dedup;

use Carbon\CarbonImmutable;

/** Dados do concurso que chegou, usados para compará-lo com os candidatos a duplicata. */
final readonly class IncomingConcurso
{
    /** @param  list<string>  $cargoKeys */
    public function __construct(
        public string $tipo,
        public ?string $numeroEdital = null,
        public ?CarbonImmutable $inscricaoFim = null,
        public array $cargoKeys = [],
    ) {}
}
