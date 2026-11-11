<?php

declare(strict_types=1);

namespace App\Application\Collection\Contracts;

use App\Application\Collection\Exceptions\SourceException;
use App\Models\Source;

/** Porta: obtém o adapter de uma fonte. */
interface AdapterResolver
{
    /** Existe um adapter implementado para esta fonte? */
    public function supports(Source $source): bool;

    /**
     * @param  array<string, mixed>  $overrides  ex.: ['ufs' => ['PR']] vindo do comando de backfill
     *
     * @throws SourceException quando o adapter não existe
     */
    public function for(Source $source, array $overrides = []): SourceAdapter;
}
