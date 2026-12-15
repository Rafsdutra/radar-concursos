<?php

declare(strict_types=1);

namespace App\Application\Collection\DTO;

use App\Domain\Concursos\Cargos\NotACargo;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;
use App\Domain\Normalization\SalaryInfo;

final readonly class RawCargo
{
    public function __construct(
        public string $nome,
        public ?int $vagas = null,
        public bool $cadastroReserva = false,
        public ?Escolaridade $escolaridade = null,
        public ?SalaryInfo $salario = null,
        public ?string $jornada = null,
        public ?string $area = null,
        public ?string $lotacao = null,
        /** Formação exigida declarada pela fonte (ex.: "graduação em qualquer área"). */
        public ?Formacao $formacao = null,
    ) {}

    public function with(
        ?int $vagas = null,
        ?bool $cadastroReserva = null,
        ?Escolaridade $escolaridade = null,
        ?SalaryInfo $salario = null,
        ?Formacao $formacao = null,
    ): self {
        return new self(
            nome: $this->nome,
            vagas: $vagas ?? $this->vagas,
            cadastroReserva: $cadastroReserva ?? $this->cadastroReserva,
            escolaridade: $escolaridade ?? $this->escolaridade,
            salario: $salario ?? $this->salario,
            jornada: $this->jornada,
            area: $this->area,
            lotacao: $this->lotacao,
            formacao: $formacao ?? $this->formacao,
        );
    }

    /** Tem vaga, cadastro reserva ou salário: um dado que só um cargo de verdade tem. */
    public function temVagaOuSalario(): bool
    {
        return $this->vagas !== null || $this->cadastroReserva || $this->salario !== null;
    }

    /** Fica de fora da lista de cargos (ver NotACargo::rejects). */
    public function naoECargo(): bool
    {
        return NotACargo::rejects($this->nome, $this->temVagaOuSalario());
    }
}
