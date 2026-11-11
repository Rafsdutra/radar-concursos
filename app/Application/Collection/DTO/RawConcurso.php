<?php

declare(strict_types=1);

namespace App\Application\Collection\DTO;

use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Normalization\SalaryInfo;
use Carbon\CarbonImmutable;

/**
 * Concurso como a fonte o descreve, antes de normalizar/deduplicar.
 * Os campos são todos opcionais: cada fonte informa o que tem.
 */
final readonly class RawConcurso
{
    /**
     * @param  list<RawCargo>  $cargos
     * @param  list<Escolaridade>  $escolaridades  níveis citados para o concurso como um todo
     * @param  list<RawDocument>  $documents
     * @param  list<string>  $links  URLs externas citadas (usadas para identificar a banca)
     */
    public function __construct(
        public string $url,
        public string $titulo,
        public string $orgaoNome,
        public ?string $uf = null,
        public ?string $municipioNome = null,
        public ?Esfera $esfera = null,
        public ?ConcursoStatus $statusHint = null,
        public ?string $tipo = null,
        public ?string $numeroEdital = null,
        public ?int $ano = null,
        public ?string $bancaNome = null,
        public ?string $urlEdital = null,
        public ?string $urlInscricao = null,
        public ?CarbonImmutable $inscricaoInicio = null,
        public ?CarbonImmutable $inscricaoFim = null,
        public ?CarbonImmutable $dataProva = null,
        public ?int $taxaMin = null,
        public ?int $taxaMax = null,
        public ?int $vagasTotal = null,
        public ?SalaryInfo $salarioFaixa = null,
        public array $escolaridades = [],
        public array $cargos = [],
        public array $documents = [],
        public array $links = [],
        public ?string $resumo = null,
        public ?string $texto = null,
        public ?CarbonImmutable $publishedAt = null,
        public float $confianca = 1.0,
        public bool $retificacao = false,
        public ?string $externalId = null,
        public ?string $rawHash = null,
        public ?string $rawPath = null,
    ) {}
}
