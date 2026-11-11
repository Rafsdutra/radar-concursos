<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Extraction;

use App\Application\Collection\DTO\RawCargo;
use App\Domain\Enums\Escolaridade;
use App\Domain\Normalization\SalaryInfo;
use Carbon\CarbonImmutable;

final readonly class ExtractedNews
{
    /**
     * @param  list<RawCargo>  $cargos
     * @param  list<Escolaridade>  $escolaridades
     */
    public function __construct(
        public array $cargos = [],
        public ?SalaryInfo $salarioFaixa = null,
        public ?CarbonImmutable $inscricaoInicio = null,
        public ?CarbonImmutable $inscricaoFim = null,
        public ?CarbonImmutable $dataProva = null,
        public ?int $taxaMin = null,
        public ?int $taxaMax = null,
        public ?string $numeroEdital = null,
        public array $escolaridades = [],
        public string $text = '',
    ) {}
}
