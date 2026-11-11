<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use DateTimeImmutable;

/**
 * Horário de silêncio do push (no fuso do usuário). Pode cruzar a meia-noite (ex.: 22:00 → 07:00).
 * Sem início ou fim definidos, nunca há silêncio.
 */
final readonly class QuietHours
{
    private ?int $start;

    private ?int $end;

    public function __construct(?string $start, ?string $end)
    {
        $this->start = self::minutes($start);
        $this->end = self::minutes($end);
    }

    public function isQuietAt(DateTimeImmutable $local): bool
    {
        if ($this->start === null || $this->end === null || $this->start === $this->end) {
            return false;
        }
        $now = (int) $local->format('G') * 60 + (int) $local->format('i');

        return $this->start < $this->end
            ? $now >= $this->start && $now < $this->end
            : $now >= $this->start || $now < $this->end;
    }

    /** Próximo fim do silêncio a partir de $local (mesmo fuso). Só faz sentido quando isQuietAt() é true. */
    public function endsAfter(DateTimeImmutable $local): DateTimeImmutable
    {
        $end = (int) $this->end;
        $candidate = $local->setTime(intdiv($end, 60), $end % 60);

        return $candidate > $local ? $candidate : $candidate->modify('+1 day');
    }

    private static function minutes(?string $time): ?int
    {
        if ($time === null || ! preg_match('/^(\d{1,2}):(\d{2})/', $time, $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }
}
