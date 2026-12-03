<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Extraction;

/**
 * Matérias de diário oficial (DOU, diários estaduais): texto a partir do HTML e a triagem
 * "é abertura de concurso/seleção?" (resultado, convocação, retificação etc. ficam de fora).
 */
final class GazetteText
{
    private const string ABERTURA = '/edital\s+(?:n[º°o.]*\s*[\d\/.-]+\s*,?\s*)?(?:de\s+)?abertura|abertura\s+(?:d[ae]s?\s+)?inscri|torna\s+p[úu]blic\w*\s+(?:a\s+|o\s+)?(?:realiza|abertura)|inscri[çc][õo]es\s+(?:estar[ãa]o\s+)?abertas|realiza[çc][ãa]o\s+(?:de\s+|do\s+)?(?:concurso\s+p[úu]blico|processo\s+seletivo)/iu';

    private const string CONCURSO = '/concurso\s+p[úu]blico|processo\s+seletivo|sele[çc][ãa]o\s+p[úu]blica/iu';

    /** Publicações sobre concurso que não são abertura. */
    private const string NAO_ABERTURA = '/homolog|resultado|convoca|retifica|prorroga|cancela|suspen|nomea|gabarito|classifica|anula|revoga|errata|reabertura|aptid[ãa]o\s+f[íi]sica|sub\s+judice/iu';

    /** Seleção de alunos (vestibular, ingresso em curso), não de servidores. */
    private const string VESTIBULAR = '/vestibular|ingresso\s+(?:no|em)\s+curso|processo\s+seletivo\s+(?:de\s+)?(?:discente|alunos|estudantes)/iu';

    /**
     * Abertura de concurso/seleção: o começo do texto anuncia a abertura e o título
     * (identificação da matéria) não é de resultado, retificação etc.
     */
    public static function isAbertura(string $titulo, string $texto): bool
    {
        $head = $titulo . ' ' . mb_substr($texto, 0, 1500);

        return preg_match(self::CONCURSO, $head) === 1
            && preg_match(self::ABERTURA, $head) === 1
            && ! self::isNotAbertura($titulo)
            && preg_match(self::VESTIBULAR, $head) !== 1;
    }

    /** Título de publicação sobre concurso que não é abertura (resultado, retificação...). */
    public static function isNotAbertura(string $titulo): bool
    {
        return preg_match(self::NAO_ABERTURA, $titulo) === 1;
    }

    /** HTML → texto com uma linha por parágrafo/linha de tabela. */
    public static function plain(string $html): string
    {
        $html = (string) preg_replace('/<\s*(?:br|\/p|\/tr|\/li|\/h\d|\/div)\b[^>]*>/i', "\n", $html);
        $html = (string) preg_replace('/<\s*\/t[dh]\s*>/i', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_map(static fn(string $l) => trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $l)), explode("\n", $text));

        return implode("\n", array_values(array_filter($lines, static fn(string $l) => $l !== '')));
    }

    /**
     * Blocos para o NewsTextExtractor: um parágrafo por linha.
     *
     * @return list<array{type: string, text: string}>
     */
    public static function blocks(string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), static fn(string $l) => $l !== ''));

        return array_map(static fn(string $l) => ['type' => 'p', 'text' => $l], $lines);
    }

    /**
     * "SECRETARIA DE ESTADO DA ADMINISTRAÇÃO (SEAD)" → "Secretaria de Estado da Administração (SEAD)".
     * Texto que já tem minúsculas fica como está; siglas entre parênteses ou depois de travessão ficam.
     */
    public static function titleCase(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (preg_match('/\p{Ll}/u', $text) === 1) {
            return $text;
        }
        $small = ['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'para', 'a', 'o', 'à', 'ao', 'na', 'no'];
        $out = [];
        $afterDash = false;
        foreach (explode(' ', $text) as $i => $w) {
            $lower = mb_strtolower($w);
            $afterDash = $afterDash || in_array($w, ['-', '–', '—'], true);
            $out[] = match (true) {
                $afterDash, str_starts_with($w, '(') => $w,
                $i > 0 && in_array($lower, $small, true) => $lower,
                default => mb_convert_case($lower, MB_CASE_TITLE),
            };
        }

        return implode(' ', $out);
    }

    /** "EDITAL Nº 85, DE 18 DE NOVEMBRO..." / "Concurso Público 001/2026" → "85/2026" / "001/2026". */
    public static function numeroEdital(string $titulo, int $year): ?string
    {
        if (preg_match('/(?:edital\s+(?:n[º°o.]*\s*)?|\bn[º°o.]+\s*|concurso\s+p[úu]blico\s*)(\d{1,4})(?:\s*\/\s*(\d{4}))?/iu', $titulo, $m) !== 1) {
            return null;
        }

        return $m[1] . '/' . ($m[2] ?? $year);
    }
}
