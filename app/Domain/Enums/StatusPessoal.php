<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum StatusPessoal: string
{
    use HasValues;

    case Interessado = 'interessado';
    case Inscrito = 'inscrito';
    case Descartado = 'descartado';

    public function label(): string
    {
        return match ($this) {
            self::Interessado => 'Interessado',
            self::Inscrito => 'Inscrito',
            self::Descartado => 'Descartado',
        };
    }
}
