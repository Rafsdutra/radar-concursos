<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;

/** Correção manual de um cargo (id null = cargo novo). Valores monetários em centavos. */
final readonly class CargoReviewData
{
    public function __construct(
        public ?int $id,
        public string $nome,
        public ?Escolaridade $escolaridade = null,
        public ?Formacao $formacao = null,
        public ?int $vagas = null,
        public bool $cadastroReserva = false,
        public ?int $salarioBase = null,
        public ?int $remuneracaoTotal = null,
        public ?string $jornada = null,
        public bool $remove = false,
    ) {}
}
