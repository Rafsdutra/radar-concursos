<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Autoridade de quem informou um dado: o edital vale mais que a notícia do agregador,
 * e a correção manual vale mais que tudo. Um dado só é sobrescrito por autoridade igual ou maior
 * (registro por campo em {@see \App\Domain\Concursos\Authority\AuthorityStamps}).
 */
enum DataAuthority: int
{
    case Fonte = 1;
    case Edital = 2;
    case Manual = 3;

    /** Quem tem esta autoridade pode sobrescrever um dado definido por $current? */
    public function overrides(self $current): bool
    {
        return $this->value >= $current->value;
    }

    public function isHigherThan(self $other): bool
    {
        return $this->value > $other->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::Fonte => 'Fonte',
            self::Edital => 'Edital',
            self::Manual => 'Revisão manual',
        };
    }
}
