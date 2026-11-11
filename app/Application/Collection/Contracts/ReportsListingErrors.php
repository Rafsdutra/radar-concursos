<?php

declare(strict_types=1);

namespace App\Application\Collection\Contracts;

/**
 * Adapters com várias páginas de listagem continuam quando uma delas falha
 * e informam os erros ao runner.
 */
interface ReportsListingErrors
{
    /** @return list<array{message: string, url: string|null}> */
    public function listingErrors(): array;
}
