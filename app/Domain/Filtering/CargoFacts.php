<?php

declare(strict_types=1);

namespace App\Domain\Filtering;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;

/**
 * O que o filtro de interesse precisa saber de um cargo. Valores monetários em centavos.
 */
final readonly class CargoFacts
{
    public function __construct(
        public string $nome,
        public ?Escolaridade $escolaridade = null,
        public bool $isTi = false,
        public bool $isTecEnfermagem = false,
        public ?Formacao $formacao = null,
        public ?int $salarioBase = null,
        public ?int $remuneracaoTotal = null,
        public ?int $salarioMin = null,
        public ?int $salarioMax = null,
        /** salarioMin/Max vieram da faixa do concurso, não do cargo */
        public bool $salarioEstimado = false,
    ) {}

    /** Áreas prioritárias: TI e Técnico em Enfermagem. */
    public function isPrioritario(): bool
    {
        return $this->isTi || $this->isTecEnfermagem;
    }
}
