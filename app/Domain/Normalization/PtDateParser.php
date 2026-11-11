<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

use Carbon\CarbonImmutable;

/**
 * Datas em português: "15 de dezembro de 2026", "1º de março", "15/12/2026", "15/12",
 * e intervalos ("de 4 a 24 de novembro de 2026", "entre 24 de outubro e 25 de novembro de 2026",
 * "14/11 a 24/11/2026", "16 a 24/11/2026").
 */
final class PtDateParser
{
    private const array MONTHS = [
        'janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6,
        'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12,
        'jan' => 1, 'fev' => 2, 'mar' => 3, 'abr' => 4, 'mai' => 5, 'jun' => 6,
        'jul' => 7, 'ago' => 8, 'set' => 9, 'out' => 10, 'nov' => 11, 'dez' => 12,
    ];

    private const string MONTH_RE = '(janeiro|fevereiro|marco|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro)';

    public static function parse(?string $text, ?CarbonImmutable $ref = null): ?CarbonImmutable
    {
        $t = self::prepare($text);
        if ($t === '') {
            return null;
        }
        $ref ??= CarbonImmutable::today();

        if (preg_match('/(\d{1,2})o? de ' . self::MONTH_RE . '(?: de (\d{4}))?/', $t, $m)) {
            return self::make((int) $m[1], self::MONTHS[$m[2]], isset($m[3]) ? (int) $m[3] : null, $ref);
        }

        if (preg_match('/(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?/', $t, $m)) {
            $year = isset($m[3]) ? (int) $m[3] : null;
            if ($year !== null && $year < 100) {
                $year += 2000;
            }

            return self::make((int) $m[1], (int) $m[2], $year, $ref);
        }

        return null;
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null} [início, fim]
     */
    public static function parseRange(?string $text, ?CarbonImmutable $ref = null): array
    {
        return self::parseAllRanges($text, $ref)[0] ?? [null, null];
    }

    /**
     * Todos os intervalos do texto, na ordem em que aparecem.
     *
     * @return list<array{0: CarbonImmutable|null, 1: CarbonImmutable|null}>
     */
    public static function parseAllRanges(?string $text, ?CarbonImmutable $ref = null): array
    {
        $t = self::prepare($text);
        $ref ??= CarbonImmutable::today();
        $found = [];

        // "de 7 de outubro de 2026 a 5 de novembro de 2026" / "entre 24 de outubro e 25 de novembro de 2026"
        // "de 4 a 24 de novembro de 2026"
        $re = '/(\d{1,2})o?(?: de ' . self::MONTH_RE . ')?(?: de (\d{4}))?\s+(?:a|e|ate)\s+(?:o dia\s+)?(\d{1,2})o? de ' . self::MONTH_RE . '(?: de (\d{4}))?/';
        if (preg_match_all($re, $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($all as $m) {
                $endYear = isset($m[6]) ? (int) $m[6][0] : null;
                $endMonth = self::MONTHS[$m[5][0]];
                $end = self::make((int) $m[4][0], $endMonth, $endYear, $ref);

                $startMonth = $m[2][0] !== '' ? self::MONTHS[$m[2][0]] : $endMonth;
                $startYear = $m[3][0] !== '' ? (int) $m[3][0] : ($end !== null ? ($startMonth > $endMonth ? $end->year - 1 : $end->year) : null);
                $found[$m[0][1]] = [self::make((int) $m[1][0], $startMonth, $startYear, $ref), $end];
            }
        }

        // "14/11 a 24/11/2026", "16 a 24/11/2026", "14/11/2026 a 24/11/2026"
        if (preg_match_all('/(\d{1,2})(?:\/(\d{1,2}))?(?:\/(\d{4}))?\s+(?:a|ate)\s+(\d{1,2})\/(\d{1,2})\/(\d{4})/', $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($all as $m) {
                $end = self::make((int) $m[4][0], (int) $m[5][0], (int) $m[6][0], $ref);
                $startMonth = $m[2][0] !== '' ? (int) $m[2][0] : (int) $m[5][0];
                $startYear = $m[3][0] !== '' ? (int) $m[3][0] : ($startMonth > (int) $m[5][0] ? (int) $m[6][0] - 1 : (int) $m[6][0]);
                $found[$m[0][1]] = [self::make((int) $m[1][0], $startMonth, $startYear, $ref), $end];
            }
        }

        ksort($found);

        return array_values($found);
    }

    private static function prepare(?string $text): string
    {
        if ($text === null) {
            return '';
        }
        // "1º" → "1o", normaliza acentos e caixa.
        $text = str_replace(['º', '°'], 'o', $text);

        return TextNormalizer::normalize($text);
    }

    private static function make(int $day, int $month, ?int $year, CarbonImmutable $ref): ?CarbonImmutable
    {
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        $y = $year ?? $ref->year;
        if (! checkdate($month, $day, $y)) {
            return null;
        }

        $date = CarbonImmutable::create($y, $month, $day)?->startOfDay();
        if ($date === null) {
            return null;
        }

        // Sem ano explícito: se ficou mais de 6 meses no passado, provavelmente é do ano seguinte.
        if ($year === null && $date->lt($ref->subMonths(6))) {
            $date = $date->addYear();
        }

        return $date;
    }
}
