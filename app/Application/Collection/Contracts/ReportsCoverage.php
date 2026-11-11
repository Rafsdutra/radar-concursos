<?php

declare(strict_types=1);

namespace App\Application\Collection\Contracts;

/**
 * Fontes com cobertura parcial (ex.: Querido Diário) informam quais territórios
 * apareceram na última coleta, para registro no painel.
 */
interface ReportsCoverage
{
    /** @return array<string, list<string>> UF → municípios (códigos IBGE) */
    public function coverage(): array;
}
