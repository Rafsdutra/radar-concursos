<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

/**
 * Interpreta valores monetários em português ("R$ 4.512,33", "R$ 5,4 mil",
 * "de R$ 3.800 a R$ 6.200", "4.512,33 + gratificação", "a definir").
 */
final class MoneyParser
{
    /**
     * Um valor: com "R$" na frente, ou em formato monetário brasileiro (milhar com ponto
     * e/ou centavos com vírgula), ou seguido de "mil". Evita capturar "40 horas".
     */
    private const string AMOUNT = '(?:r\$\s*(?<a1>\d[\d.]*(?:,\d{1,2})?)(?<m1>\s*mil\b)?'
        . '|(?<a2>\d{1,3}(?:\.\d{3})+(?:,\d{2})?|\d+,\d{2})(?<m2>\s*mil\b)?'
        . '|(?<a3>\d+(?:,\d+)?)(?<m3>\s*mil\b))';

    /** Mesmo padrão, sem grupos nomeados, para compor regex com dois valores. */
    private static function anon(): string
    {
        return (string) preg_replace('/\(\?<[a-z0-9]+>/', '(?:', self::AMOUNT);
    }

    /** "4.512,33" → 451233; "5,4" + mil → 540000; "7.997" → 799700. */
    public static function toCentavos(string $number, bool $mil = false): ?int
    {
        $number = trim($number);
        if ($number === '' || ! preg_match('/\d/', $number)) {
            return null;
        }

        $normalized = str_replace('.', '', $number);
        $normalized = str_replace(',', '.', $normalized);
        if (! is_numeric($normalized)) {
            return null;
        }

        $value = (float) $normalized;
        if ($mil) {
            $value *= 1000;
        }

        return (int) round($value * 100);
    }

    /** @return list<int> todos os valores encontrados, em centavos, na ordem do texto */
    public static function amounts(string $text): array
    {
        if (! preg_match_all('/' . self::AMOUNT . '/iu', $text, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $out = [];
        foreach ($matches as $m) {
            foreach ([1, 2, 3] as $i) {
                $num = $m["a{$i}"] ?? '';
                if ($num !== '') {
                    $cents = self::toCentavos($num, ($m["m{$i}"] ?? '') !== '');
                    if ($cents !== null && $cents > 0) {
                        $out[] = $cents;
                    }
                    break;
                }
            }
        }

        return $out;
    }

    public static function parse(?string $text): SalaryInfo
    {
        $raw = $text === null ? null : trim($text);
        if ($raw === null || $raw === '') {
            return SalaryInfo::unknown($raw);
        }

        $t = mb_strtolower($raw);
        $amounts = self::amounts($t);

        if ($amounts === []) {
            return SalaryInfo::unknown($raw);
        }

        // Faixa: "de X a Y", "entre X e Y", "X a Y", "X até Y"
        if (count($amounts) >= 2 && preg_match('/' . self::anon() . '\s*(?:a|e|até|ate|-|–)\s*' . self::anon() . '/iu', $t)) {
            $hasPlus = (bool) preg_match('/\+/', $t);
            if (! $hasPlus) {
                return new SalaryInfo(min: min($amounts[0], $amounts[1]), max: max($amounts[0], $amounts[1]), text: $raw);
            }
        }

        // "X + Y" (vencimento + gratificação com valor)
        if (count($amounts) >= 2 && preg_match('/' . self::anon() . '\s*\+\s*' . self::anon() . '/iu', $t)) {
            return new SalaryInfo(base: $amounts[0], total: $amounts[0] + $amounts[1], text: $raw);
        }

        // "X + gratificação/adicional" sem valor: só o vencimento é conhecido
        if (preg_match('/\+\s*(gratifica|adiciona|aux[ií]lio|benef|vantage|abono)/u', $t)) {
            return new SalaryInfo(base: $amounts[0], text: $raw);
        }

        // "até X": só o teto é conhecido
        if (preg_match('/(até|ate|chegam? a|podem? chegar a)\s*' . self::anon() . '/iu', $t) && count($amounts) === 1) {
            return new SalaryInfo(max: $amounts[0], text: $raw);
        }

        $value = $amounts[0];
        if (preg_match('/vencimento|sal[aá]rio[- ]base|b[aá]sico/u', $t) && ! preg_match('/remunera/u', $t)) {
            return new SalaryInfo(base: $value, text: $raw);
        }

        return new SalaryInfo(base: $value, total: $value, text: $raw);
    }
}
