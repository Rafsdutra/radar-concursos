<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * Leitura tipada de dados soltos (JSON gravado, snapshots, configurações): o domínio trabalha
 * com tipos certos, e o que não é do tipo esperado vira o valor neutro em vez de quebrar.
 */
final class Typed
{
    public static function string(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    public static function int(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    public static function bool(mixed $value, bool $default = false): bool
    {
        return is_scalar($value) ? (bool) $value : $default;
    }

    /** @return list<string> */
    public static function strings(mixed $value): array
    {
        return array_values(array_map(strval(...), array_filter((array) $value, is_scalar(...))));
    }

    /** @return list<int> */
    public static function ints(mixed $value): array
    {
        return array_values(array_map(intval(...), array_filter((array) $value, is_numeric(...))));
    }

    /** @return array<string, mixed> */
    public static function map(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $map = [];
        foreach ($value as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }

    /** @return list<array<string, mixed>> */
    public static function maps(mixed $value): array
    {
        return array_values(array_map(self::map(...), array_filter((array) $value, is_array(...))));
    }
}
