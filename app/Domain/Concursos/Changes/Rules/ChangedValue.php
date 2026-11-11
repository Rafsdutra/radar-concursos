<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes\Rules;

/** Um valor "mudou" só se já era conhecido e agora é diferente (preencher um vazio não conta). */
final class ChangedValue
{
    /**
     * @param  array<string, mixed>  $prev
     * @param  array<string, mixed>  $curr
     */
    public static function changed(array $prev, array $curr, string $key): bool
    {
        return ($prev[$key] ?? null) !== null && ($prev[$key] ?? null) !== ($curr[$key] ?? null);
    }
}
