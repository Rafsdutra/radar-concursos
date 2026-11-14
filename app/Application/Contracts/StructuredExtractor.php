<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Documents\LlmExtraction;
use App\Application\Documents\LlmRequest;

/**
 * Porta: extração estruturada (JSON validado por schema) dos dados de um edital via LLM, na hora.
 * Lança exceção em falha de rede/API; devolve null se o modelo recusar ou a saída não servir.
 */
interface StructuredExtractor
{
    public function extract(LlmRequest $request): ?LlmExtraction;
}
