<?php

declare(strict_types=1);

namespace App\Application\Contracts;

/**
 * Porta: liga/desliga o uso da IA em tempo de execução (pelo admin). Só tem efeito quando o servidor
 * está configurado para a IA (LLM_EXTRACTION_ENABLED e chave da API).
 */
interface LlmSwitch
{
    /** Servidor configurado para a IA (variáveis de ambiente). */
    public function available(): bool;

    /** Configurado e ligado pelo admin: só então há chamadas à API. */
    public function isOn(): bool;

    public function set(bool $on): void;
}
