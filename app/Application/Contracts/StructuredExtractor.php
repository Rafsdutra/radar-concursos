<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Documents\LlmExtraction;

/**
 * Porta: extração estruturada (JSON validado por schema) dos dados de um edital via LLM.
 * Lança exceção em falha de rede/API; devolve null se o modelo recusar ou a saída não servir.
 */
interface StructuredExtractor
{
    /**
     * @param  array{orgao: string, titulo: string, uf: string|null}  $context
     */
    public function extract(string $text, array $context): ?LlmExtraction;
}
