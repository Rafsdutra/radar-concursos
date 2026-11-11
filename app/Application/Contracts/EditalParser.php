<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Documents\EditalData;
use Carbon\CarbonImmutable;

/** Porta: lê o texto de um edital (quadro de cargos, cronograma, taxas) por regras. */
interface EditalParser
{
    public function parse(string $text, CarbonImmutable $reference): EditalData;
}
