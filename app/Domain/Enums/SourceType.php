<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum SourceType: string
{
    use HasValues;

    case Agregador = 'agregador';
    case Banca = 'banca';
    case DiarioOficial = 'diario_oficial';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Agregador => 'Agregador',
            self::Banca => 'Banca',
            self::DiarioOficial => 'Diário oficial',
            self::Manual => 'Manual',
        };
    }

    /** Frequência padrão de coleta, em minutos (0 = sob demanda). */
    public function defaultFrequencyMinutes(): int
    {
        return match ($this) {
            self::Agregador => 180,
            self::Banca => 360,
            self::DiarioOficial => 1440,
            self::Manual => 0,
        };
    }
}
