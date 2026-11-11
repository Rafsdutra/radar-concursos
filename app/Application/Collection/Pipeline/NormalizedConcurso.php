<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

use App\Domain\Enums\Esfera;
use App\Domain\Enums\Poder;

/** Identidade e localização de um concurso coletado, já normalizadas. */
final readonly class NormalizedConcurso
{
    /** @param  list<string>  $cargoKeys */
    public function __construct(
        public ?string $uf,
        public ?int $municipioId,
        public string $orgaoNome,
        public string $orgaoKey,
        public Esfera $esfera,
        public Poder $poder,
        public string $tipo,
        public string $fingerprint,
        public array $cargoKeys,
    ) {}

    /** Chave que serializa o processamento do mesmo órgão (evita duplicata por corrida). */
    public function lockKey(): string
    {
        return $this->orgaoKey . '|' . $this->uf;
    }
}
