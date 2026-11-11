<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Concursos\Bancas\BancaCandidate;

/** Porta: bancas organizadoras ativas (para identificar a banca de um concurso). */
interface BancaCatalog
{
    /** @return list<BancaCandidate> */
    public function active(): array;
}
