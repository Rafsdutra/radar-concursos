<?php

declare(strict_types=1);

namespace App\Application\Collection\Contracts;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawItem;
use App\Application\Collection\DTO\SourceHealth;

/**
 * Contrato de uma fonte de dados. Cada site/API é uma implementação.
 *
 * Implementações recebem no construtor o model Source, o PoliteHttpClient e o
 * array de configuração (Source::config mesclado com overrides do comando).
 */
interface SourceAdapter
{
    /** @return iterable<RawItem> */
    public function fetchListing(): iterable;

    public function fetchDetail(RawItem $item): RawConcurso;

    public function health(): SourceHealth;
}
