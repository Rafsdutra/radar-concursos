<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Qual valor de remuneração o filtro compara com o mínimo. */
enum SalarioCampo: string
{
    use HasValues;

    case SalarioBase = 'salario_base';
    case RemuneracaoTotal = 'remuneracao_total';

    public function label(): string
    {
        return match ($this) {
            self::SalarioBase => 'Vencimento básico',
            self::RemuneracaoTotal => 'Remuneração total',
        };
    }
}
