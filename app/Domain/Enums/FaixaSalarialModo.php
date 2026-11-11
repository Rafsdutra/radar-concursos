<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Em faixas salariais ("de R$ 3.800 a R$ 6.200"), qual extremo o filtro usa. */
enum FaixaSalarialModo: string
{
    use HasValues;

    case Maximo = 'max';
    case Minimo = 'min';

    public function label(): string
    {
        return match ($this) {
            self::Maximo => 'Valor máximo da faixa',
            self::Minimo => 'Valor mínimo da faixa',
        };
    }
}
