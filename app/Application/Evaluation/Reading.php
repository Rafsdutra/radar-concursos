<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Documents\EditalData;
use App\Application\Documents\LlmPayload;
use Carbon\CarbonImmutable;

/** O que uma leitura do edital trouxe (regras, IA ou o resultado conciliado). */
final readonly class Reading
{
    /**
     * @param  list<RawCargo>  $cargos
     * @param  int  $conflicts  divergências mandadas para a revisão humana (só no conciliado)
     */
    public function __construct(
        public array $cargos,
        public ?string $numeroEdital = null,
        public ?CarbonImmutable $inscricaoInicio = null,
        public ?CarbonImmutable $inscricaoFim = null,
        public ?CarbonImmutable $dataProva = null,
        public ?int $taxaMin = null,
        public ?int $taxaMax = null,
        public int $conflicts = 0,
    ) {}

    public static function fromRules(EditalData $data): self
    {
        return new self(
            cargos: $data->cargos,
            numeroEdital: $data->numeroEdital,
            inscricaoInicio: $data->inscricaoInicio,
            inscricaoFim: $data->inscricaoFim,
            dataProva: $data->dataProva,
            taxaMin: $data->taxaMin,
            taxaMax: $data->taxaMax,
        );
    }

    /** @param  array<string, mixed>  $payload  resposta da IA (formato de EditalSchema) */
    public static function fromLlm(array $payload): self
    {
        return new self(
            cargos: LlmPayload::cargos($payload),
            numeroEdital: is_string($payload['numero_edital'] ?? null) ? $payload['numero_edital'] : null,
            inscricaoInicio: LlmPayload::date($payload['inscricao_inicio'] ?? null),
            inscricaoFim: LlmPayload::date($payload['inscricao_fim'] ?? null),
            dataProva: LlmPayload::date($payload['data_prova'] ?? null),
            taxaMin: LlmPayload::cents($payload['taxa_min_reais'] ?? null),
            taxaMax: LlmPayload::cents($payload['taxa_max_reais'] ?? null),
        );
    }
}
