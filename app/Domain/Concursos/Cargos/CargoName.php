<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

/**
 * Comparações de nomes de cargo (sempre sobre o nome e o texto normalizados pelo TextNormalizer).
 *
 * - contained(): as palavras significativas de um nome estão todas no outro ("Desenvolvimento
 *   Sistemas" ↔ "Técnico em Desenvolvimento de Sistemas").
 * - isPartOf(): o primeiro é um pedaço do segundo ("de Votorantim" ⊂ "Agente Comunitário de Saúde
 *   UBS Votorantim").
 * - foundIn(): há evidência do nome no texto do edital — todas as palavras perto umas das outras.
 *   O quadro de cargos quebra o nome em várias linhas e intercala outras colunas, então a busca é por
 *   proximidade, não pelo nome inteiro.
 */
final class CargoName
{
    /** Distância máxima, em caracteres do texto normalizado, entre as palavras de um nome. */
    public const int WINDOW = 160;

    private const array STOPWORDS = ['das', 'dos', 'com', 'para'];

    /** Siglas que as fontes usam no lugar do nome por extenso ("Analista de Conteúdo e IA"). */
    private const array SIGLAS = [
        'ia' => 'inteligencia artificial',
        'ti' => 'tecnologia da informacao',
        'tic' => 'tecnologia da informacao e comunicacao',
        'rh' => 'recursos humanos',
    ];

    /**
     * Identidade do cargo para comparar nomes: o nome normalizado com as siglas por extenso.
     * "analista de conteudo e ia" e "analista de conteudo e inteligencia artificial" são o mesmo cargo.
     */
    public static function identity(string $normalized): string
    {
        return implode(' ', array_map(static fn(string $w) => self::SIGLAS[$w] ?? $w, explode(' ', $normalized)));
    }

    /** @return list<string> */
    public static function words(string $normalized): array
    {
        return array_values(array_unique(array_filter(
            explode(' ', $normalized),
            static fn(string $w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true),
        )));
    }

    public static function contained(string $a, string $b): bool
    {
        [$wa, $wb] = [self::words($a), self::words($b)];
        if ($wa === [] || $wb === []) {
            return false;
        }
        [$short, $long] = count($wa) <= count($wb) ? [$wa, $wb] : [$wb, $wa];

        return array_diff($short, $long) === [];
    }

    public static function isPartOf(string $part, string $whole): bool
    {
        $words = self::words($part);

        return $words !== [] && $part !== $whole && array_diff($words, self::words($whole)) === [];
    }

    /**
     * O nome é pedaço de um dos outros ou mistura de dois deles: linhas vizinhas do quadro coladas
     * ("Esperança Agente Comunitário de Saúde UBS Caic" = "... UBS Esperança" + "... UBS Caic").
     *
     * @param  list<string>  $names
     */
    public static function coveredBy(string $name, array $names): bool
    {
        $words = self::words($name);
        if ($words === [] || in_array($name, $names, true)) {
            return false;
        }
        $sets = array_map(self::words(...), $names);
        foreach ($sets as $i => $a) {
            if (array_diff($words, $a) === []) {
                return true;
            }
            foreach (array_slice($sets, $i + 1) as $b) {
                if (array_diff($words, $a, $b) === []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * $read casou com $suggested, mas tem palavras a mais que são todas de outros cargos da lista:
     * a leitura grudou no nome um pedaço da linha vizinha ("Galvani Agente de Combate às Endemias",
     * com "Galvani" vindo de "Agente Comunitário de Saúde UBS Galvani").
     *
     * @param  list<string>  $others  os outros nomes da lista sugerida
     */
    public static function contaminated(string $read, string $suggested, array $others): bool
    {
        $extra = array_diff(self::words($read), self::words($suggested));
        if ($extra === []) {
            return false;
        }
        $elsewhere = array_merge(...array_map(self::words(...), array_values(array_diff($others, [$suggested]))) ?: [[]]);

        return array_diff($extra, $elsewhere) === [];
    }

    /** @param  string  $normalizedText  texto do edital já passado pelo TextNormalizer */
    public static function foundIn(string $normalizedName, string $normalizedText): bool
    {
        $words = self::words($normalizedName);
        if ($words === [] || $normalizedText === '') {
            return false;
        }
        $text = " {$normalizedText} ";
        if (str_contains($text, " {$normalizedName} ")) {
            return true;
        }

        $positions = [];
        foreach ($words as $word) {
            $positions[$word] = self::positions($text, $word);
            if ($positions[$word] === []) {
                return false;
            }
        }
        // Parte da palavra mais rara e procura as outras em volta de cada ocorrência.
        uasort($positions, static fn(array $a, array $b) => count($a) <=> count($b));
        $anchor = array_shift($positions);
        foreach ($anchor as $at) {
            $near = true;
            foreach ($positions as $others) {
                if (! self::anyBetween($others, $at - self::WINDOW, $at + self::WINDOW)) {
                    $near = false;
                    break;
                }
            }
            if ($near) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> */
    private static function positions(string $text, string $word): array
    {
        $found = [];
        $needle = " {$word} ";
        $offset = 0;
        while (($at = strpos($text, $needle, $offset)) !== false && count($found) < 500) {
            $found[] = $at;
            $offset = $at + 1;
        }

        return $found;
    }

    /** @param  list<int>  $positions */
    private static function anyBetween(array $positions, int $from, int $to): bool
    {
        foreach ($positions as $at) {
            if ($at >= $from && $at <= $to) {
                return true;
            }
        }

        return false;
    }
}
