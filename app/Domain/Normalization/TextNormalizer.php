<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

use Transliterator;

/**
 * Normalização de texto para comparação: minúsculas, sem acento, sem pontuação
 * redundante e com espaços colapsados. Só depende da extensão intl (PHP puro).
 */
final class TextNormalizer
{
    private static ?Transliterator $transliterator = null;

    public static function normalize(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = self::ascii(mb_strtolower(trim($text)));
        $text = (string) preg_replace('/[^a-z0-9\/\-\s]/', ' ', $text);

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    /** "São José, nº 1" → "Sao Jose, no 1". */
    public static function ascii(string $text): string
    {
        // Indicadores ordinais e grau não são cobertos pela regra Latin-ASCII do ICU.
        $text = strtr($text, ['º' => 'o', 'ª' => 'a', '°' => 'o']);
        self::$transliterator ??= Transliterator::create('Any-Latin; Latin-ASCII');

        $ascii = self::$transliterator?->transliterate($text);

        return is_string($ascii) ? $ascii : $text;
    }
}
