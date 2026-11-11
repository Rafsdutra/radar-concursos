<?php

declare(strict_types=1);

namespace App\Application\Contracts;

/** Porta: UFs e municípios (IBGE). */
interface Geography
{
    /** Sigla válida em maiúsculas, ou null se não existir. */
    public function uf(?string $sigla): ?string;

    /** Código IBGE do município (busca exata e, em seguida, aproximada). */
    public function municipioId(string $nome, string $uf): ?int;
}
