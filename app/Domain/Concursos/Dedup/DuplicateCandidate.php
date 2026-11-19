<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Dedup;

use Carbon\CarbonImmutable;

/** Concurso já cadastrado que pode ser o mesmo que acabou de chegar de uma fonte. */
final readonly class DuplicateCandidate
{
    /**
     * @param  list<string>  $cargoKeys  nomes normalizados dos cargos
     * @param  list<int>  $sourceIds  fontes que já trouxeram este concurso
     * @param  int|null  $salarioFaixaMax  teto salarial do concurso, em centavos (assinatura)
     */
    public function __construct(
        public int $concursoId,
        public float $orgaoSimilarity,
        public string $tipo,
        public ?string $numeroEdital = null,
        public ?CarbonImmutable $inscricaoFim = null,
        public array $cargoKeys = [],
        public string $orgaoKey = '',
        public array $sourceIds = [],
        public ?CarbonImmutable $dataProva = null,
        public ?int $salarioFaixaMax = null,
    ) {}
}
