<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Documents\EditalData;
use App\Application\Evaluation\Reading;

/**
 * Porta: roda o caminho de produção (regras com autoridade de edital, depois a conciliação com a
 * resposta da IA) sem deixar rastro, e devolve o que o usuário veria.
 */
interface ReconciliationSandbox
{
    /** @param  array<string, mixed>  $llmPayload */
    public function reconcile(EditalData $rules, array $llmPayload): Reading;
}
