<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

/**
 * Identifica cargos de Tecnologia da Informação pelo nome/área.
 */
final class TiDetector
{
    private const string PATTERN = '/\b('
        . 'tecnologia da informacao|tecnologia de informacao|\bti\b|\btic\b|informatica|ciencia da computacao|computacao'
        . '|sistemas? de informac|analista de sistemas?|analista de suporte|desenvolvedor|programador|desenvolvimento de sistemas'
        . '|engenh\w* de software|engenh\w* de dados|banco de dados|\bdba\b|administrador de (banco de dados|redes|sistemas)'
        . '|redes de computadores|analista de redes|tecnico em redes|infraestrutura de ti|seguranca da informacao|seguranca cibernetica'
        . '|ciberseguranca|ciencia de dados|cientista de dados|analista de dados|devops|suporte tecnico|tecnico de suporte'
        . '|tecnico em informatica|tecnico de informatica|processamento de dados|analista de ti|tecnologo em (analise|redes|gestao da ti)'
        . ')/';

    /** Cargos de ensino de informática não são cargos de TI. */
    private const string DOCENCIA = '/^(professor|professora|docente|instrutor|instrutora|monitor|educador|tutor)\b/';

    public static function isTi(string $cargo, ?string $area = null): bool
    {
        if (preg_match(self::DOCENCIA, TextNormalizer::normalize($cargo))) {
            return false;
        }
        $t = TextNormalizer::normalize($cargo . ' ' . ($area ?? ''));

        return (bool) preg_match(self::PATTERN, $t);
    }
}
