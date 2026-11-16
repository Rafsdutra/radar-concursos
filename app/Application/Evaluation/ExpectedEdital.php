<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Domain\Support\Typed;

/**
 * Gabarito de um edital (`esperado.json`): o que uma leitura perfeita traria.
 * Campo nulo = o edital não informa; não entra na conta.
 */
final readonly class ExpectedEdital
{
    /** @param  list<ExpectedCargo>  $cargos */
    public function __construct(
        public array $cargos,
        public ?string $numeroEdital = null,
        public ?string $inscricaoInicio = null,
        public ?string $inscricaoFim = null,
        public ?string $dataProva = null,
        public ?int $taxaMin = null,
        public ?int $taxaMax = null,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $date = static fn(string $k) => isset($data[$k]) ? Typed::string($data[$k]) : null;
        $cents = static fn(string $k) => is_numeric($data[$k] ?? null) ? (int) round((float) $data[$k] * 100) : null;

        return new self(
            cargos: array_map(ExpectedCargo::fromArray(...), Typed::maps($data['cargos'] ?? [])),
            numeroEdital: $date('numero_edital'),
            inscricaoInicio: $date('inscricao_inicio'),
            inscricaoFim: $date('inscricao_fim'),
            dataProva: $date('data_prova'),
            taxaMin: $cents('taxa_min_reais'),
            taxaMax: $cents('taxa_max_reais'),
        );
    }
}
