<?php

declare(strict_types=1);

namespace App\Domain\Concursos;

/**
 * Identidade de um concurso entre fontes: órgão normalizado + UF + ano + nº do edital + tipo.
 * Sem nº de edital, a fingerprint é fraca e a deduplicação usa similaridade (DuplicatePolicy).
 */
final class Fingerprint
{
    public static function make(string $orgaoKey, ?string $uf, ?int $ano, ?string $numeroEdital, string $tipo): string
    {
        return hash('sha256', implode('|', [
            $orgaoKey,
            $uf ?? '',
            $ano ?? '',
            self::normalizeEdital($numeroEdital) ?? '',
            $tipo,
        ]));
    }

    /** "001/2026", "1/2026", "01 / 2026" → "1/2026". */
    public static function normalizeEdital(?string $numero): ?string
    {
        if ($numero === null || ! preg_match('/(\d+)\s*\/\s*(\d{4})/', $numero, $m)) {
            return null;
        }

        return ((int) $m[1]) . '/' . $m[2];
    }
}
