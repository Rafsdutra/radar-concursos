<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\DTO\RawCargo;
use App\Domain\Enums\Escolaridade;
use Carbon\CarbonImmutable;

/** O que a leitura do texto de um edital conseguiu identificar. */
final readonly class EditalData
{
    public const string GAP_CARGOS = 'cargos';

    public const string GAP_SALARIO = 'salario';

    public const string GAP_INSCRICOES = 'inscricoes';

    public const string GAP_ESCOLARIDADE = 'escolaridade';

    /**
     * @param  list<RawCargo>  $cargos
     * @param  list<Escolaridade>  $escolaridades
     */
    public function __construct(
        public array $cargos = [],
        public ?CarbonImmutable $inscricaoInicio = null,
        public ?CarbonImmutable $inscricaoFim = null,
        public ?CarbonImmutable $dataProva = null,
        public ?int $taxaMin = null,
        public ?int $taxaMax = null,
        public ?string $numeroEdital = null,
        public array $escolaridades = [],
    ) {}

    /** @return list<string> o que ficou faltando (candidatos à extração via LLM / revisão) */
    public function gaps(): array
    {
        $gaps = [];
        if ($this->cargos === []) {
            $gaps[] = self::GAP_CARGOS;
        } else {
            if (array_filter($this->cargos, static fn(RawCargo $c) => $c->salario === null || $c->salario->isUnknown()) !== []) {
                $gaps[] = self::GAP_SALARIO;
            }
            if (array_filter($this->cargos, static fn(RawCargo $c) => $c->escolaridade === null) !== []) {
                $gaps[] = self::GAP_ESCOLARIDADE;
            }
        }
        if ($this->inscricaoFim === null) {
            $gaps[] = self::GAP_INSCRICOES;
        }

        return $gaps;
    }

    /** Confiança da extração por regras (0–1). */
    public function confianca(): float
    {
        return match (true) {
            $this->cargos === [] => 0.4,
            $this->gaps() === [] => 0.9,
            default => 0.7,
        };
    }
}
