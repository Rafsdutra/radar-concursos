<?php

declare(strict_types=1);

namespace App\Application\Geography;

use JsonSerializable;

/** Município (IBGE) devolvido pelas consultas de geografia. */
final readonly class MunicipioRef implements JsonSerializable
{
    public function __construct(
        public int $ibgeId,
        public string $nome,
        public string $uf,
    ) {}

    /** @return array{ibge_id: int, nome: string, uf: string} */
    public function jsonSerialize(): array
    {
        return ['ibge_id' => $this->ibgeId, 'nome' => $this->nome, 'uf' => $this->uf];
    }
}
