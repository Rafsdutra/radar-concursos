<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Autoridade de quem informou um dado: o edital vale mais que a notícia do agregador,
 * e a correção manual vale mais que tudo. Um dado só é sobrescrito por autoridade igual ou maior.
 */
enum DataAuthority: int
{
    case Fonte = 1;
    case Edital = 2;
    case Manual = 3;

    /**
     * @param  array<string, int>  $current  autoridade registrada por campo
     */
    public function canOverwrite(array $current, string $field): bool
    {
        return ($current[$field] ?? self::Fonte->value) <= $this->value;
    }

    /**
     * Registra a autoridade de um campo (só guarda o que é maior que "fonte").
     *
     * @param  array<string, int>  $current
     * @return array<string, int>
     */
    public function stamp(array $current, string $field): array
    {
        if ($this !== self::Fonte) {
            $current[$field] = max($current[$field] ?? 0, $this->value);
        }

        return $current;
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
