<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

use App\Domain\Enums\Escolaridade;
use App\Domain\Support\Typed;

/** Um cargo do gabarito, conferido no edital. Campo nulo = o edital não informa (não é avaliado). */
final readonly class ExpectedCargo
{
    public function __construct(
        public string $nome,
        public ?int $vagas = null,
        public bool $cadastroReserva = false,
        public ?Escolaridade $escolaridade = null,
        /** Vencimento básico, em centavos (o salário que o sistema mostra). */
        public ?int $salario = null,
        public ?string $jornada = null,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            nome: Typed::string($data['nome'] ?? null),
            vagas: isset($data['vagas']) ? Typed::int($data['vagas']) : null,
            cadastroReserva: Typed::bool($data['cadastro_reserva'] ?? false),
            escolaridade: Escolaridade::tryFrom(Typed::string($data['escolaridade'] ?? null)),
            salario: is_numeric($data['salario_reais'] ?? null) ? (int) round((float) $data['salario_reais'] * 100) : null,
            jornada: isset($data['jornada']) ? Typed::string($data['jornada']) : null,
        );
    }
}
