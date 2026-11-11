<?php

declare(strict_types=1);

namespace App\Application\Contracts;

/** Porta: tarefas em segundo plano (implementada com a fila do Laravel). */
interface JobScheduler
{
    /** @param  array{ufs?: list<string>, force?: bool, recheck?: bool, limit?: int|null}  $options */
    public function runSource(int $sourceId, string $trigger, array $options = []): void;

    public function reclassifyAll(): void;

    /** Despacha os alertas pendentes (eventos novos e pushes adiados). */
    public function dispatchAlerts(): void;

    /** Processa os editais/retificações pendentes (download + extração). */
    public function processPendingDocuments(): void;

    /** Extração estruturada via LLM das lacunas de um edital (se habilitada). */
    public function extractWithLlm(int $documentId): void;
}
