<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Dedup;

use Carbon\CarbonImmutable;

/** Dados do concurso que chegou, usados para compará-lo com os candidatos a duplicata. */
final readonly class IncomingConcurso
{
    /**
     * @param  list<string>  $cargoKeys
     * @param  int|null  $exclusiveSourceId  fonte em que cada URL é um concurso (banca): outro
     *                                       concurso já trazido por ela, noutra URL, é outro concurso
     * @param  int|null  $salarioFaixaMax  teto salarial do concurso, em centavos (assinatura)
     */
    public function __construct(
        public string $tipo,
        public ?string $numeroEdital = null,
        public ?CarbonImmutable $inscricaoFim = null,
        public array $cargoKeys = [],
        public string $orgaoKey = '',
        public ?int $exclusiveSourceId = null,
        public ?CarbonImmutable $dataProva = null,
        public ?int $salarioFaixaMax = null,
    ) {}
}
