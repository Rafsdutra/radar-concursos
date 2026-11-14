<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Documents\LlmBatchItem;
use App\Application\Documents\LlmRequest;

/**
 * Porta: a mesma extração estruturada, em lote assíncrono (metade do preço; resultado em até 24 h,
 * em geral menos de 1 h). Lança exceção em falha de rede/API.
 */
interface BatchStructuredExtractor
{
    /**
     * @param  non-empty-list<LlmRequest>  $requests
     * @return string id do lote
     */
    public function submit(array $requests): string;

    /**
     * @return list<LlmBatchItem>|null null enquanto o lote não terminou
     */
    public function collect(string $batchId): ?array;
}
