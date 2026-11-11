<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum Esfera: string
{
    use HasValues;

    case Municipal = 'municipal';
    case Estadual = 'estadual';
    case Federal = 'federal';

    public function label(): string
    {
        return match ($this) {
            self::Municipal => 'Municipal',
            self::Estadual => 'Estadual',
            self::Federal => 'Federal',
        };
    }
}
