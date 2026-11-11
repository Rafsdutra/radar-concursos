<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum Escolaridade: string
{
    use HasValues;

    case Fundamental = 'fundamental';
    case Medio = 'medio';
    case Tecnico = 'tecnico';
    case Superior = 'superior';

    public function label(): string
    {
        return match ($this) {
            self::Fundamental => 'Fundamental',
            self::Medio => 'Médio',
            self::Tecnico => 'Técnico',
            self::Superior => 'Superior',
        };
    }

    /** Nível usado pelo filtro: técnico conta como médio. */
    public function nivelFiltro(): self
    {
        return $this === self::Tecnico ? self::Medio : $this;
    }
}
