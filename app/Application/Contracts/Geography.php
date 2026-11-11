<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Geography\MunicipioRef;

/** Porta: UFs e municípios (IBGE). */
interface Geography
{
    /** Sigla válida em maiúsculas, ou null se não existir. */
    public function uf(?string $sigla): ?string;

    /** Código IBGE do município (busca exata e, em seguida, aproximada). */
    public function municipioId(string $nome, string $uf): ?int;

    /**
     * Autocomplete: prefixo e similaridade, sem acentos.
     *
     * @param  list<string>  $ufs  restringe às UFs (vazio = todas)
     * @return list<MunicipioRef>
     */
    public function searchMunicipios(string $term, array $ufs = [], int $limit = 15): array;

    /**
     * @param  list<int>  $ibgeIds
     * @return list<MunicipioRef>
     */
    public function municipiosByIds(array $ibgeIds): array;

    /**
     * UFs para seleção, as monitoradas primeiro.
     *
     * @return list<array{sigla: string, nome: string, monitorada: bool}>
     */
    public function ufs(): array;

    /** @return list<string> siglas das UFs monitoradas */
    public function monitoredUfs(): array;
}
