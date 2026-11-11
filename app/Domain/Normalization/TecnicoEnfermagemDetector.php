<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

/**
 * Identifica cargos de Técnico em Enfermagem (área prioritária, no mesmo patamar de TI).
 * Não inclui Enfermeiro (superior com registro próprio) nem Auxiliar de Enfermagem.
 */
final class TecnicoEnfermagemDetector
{
    /** Texto já normalizado (sem acento/pontuação): "técnico(a) de enfermagem" vira "tecnico a de enfermagem". */
    private const string PATTERN = '/\b(tecnic[oa]|tec)( a)? (em|de|da) enfermagem\b/';

    public static function matches(string $cargo): bool
    {
        return (bool) preg_match(self::PATTERN, TextNormalizer::normalize($cargo));
    }
}
