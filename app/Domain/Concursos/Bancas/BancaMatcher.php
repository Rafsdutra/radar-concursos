<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Bancas;

use App\Domain\Normalization\TextNormalizer;

/**
 * Identifica a banca organizadora citada num texto: pelo domínio do site (links ou texto),
 * por nomes alternativos ou pela sigla em caixa alta — nessa ordem de confiança.
 */
final class BancaMatcher
{
    /**
     * @param  list<BancaCandidate>  $bancas
     * @param  list<string>  $links
     */
    public function match(string $text, array $links, array $bancas): ?BancaCandidate
    {
        if ($bancas === []) {
            return null;
        }

        return $this->byHost($text, $links, $bancas)
            ?? $this->byAlias($text, $bancas)
            ?? $this->bySigla($text, $bancas);
    }

    /**
     * @param  list<string>  $links
     * @param  list<BancaCandidate>  $bancas
     */
    private function byHost(string $text, array $links, array $bancas): ?BancaCandidate
    {
        $hosts = [];
        foreach ($links as $l) {
            $h = parse_url($l, PHP_URL_HOST);
            if (is_string($h)) {
                $hosts[] = self::bareHost($h);
            }
        }
        // Domínios citados no texto ("www.consulpam.com.br")
        if (preg_match_all('/\b(?:www\.)?([a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:org|com|gov|edu|net)(?:\.br)?)\b/i', $text, $m)) {
            foreach ($m[1] as $h) {
                $hosts[] = self::bareHost($h);
            }
        }

        foreach ($bancas as $banca) {
            $site = $banca->site !== null ? parse_url($banca->site, PHP_URL_HOST) : null;
            if (! is_string($site) || $site === '') {
                continue;
            }
            $bare = self::bareHost($site);
            foreach ($hosts as $h) {
                if ($h === $bare || str_ends_with($h, '.' . $bare)) {
                    return $banca;
                }
            }
        }

        return null;
    }

    /** @param  list<BancaCandidate>  $bancas */
    private function byAlias(string $text, array $bancas): ?BancaCandidate
    {
        $normalized = ' ' . TextNormalizer::normalize($text) . ' ';
        foreach ($bancas as $banca) {
            foreach ([$banca->nome, ...$banca->aliases] as $alias) {
                $a = TextNormalizer::normalize($alias);
                if (mb_strlen($a) >= 6 && str_contains($normalized, ' ' . $a . ' ')) {
                    return $banca;
                }
            }
        }

        return null;
    }

    /** @param  list<BancaCandidate>  $bancas */
    private function bySigla(string $text, array $bancas): ?BancaCandidate
    {
        foreach ($bancas as $banca) {
            $sigla = $banca->sigla;
            if ($sigla !== null && mb_strlen($sigla) >= 3
                && preg_match('/(?<![\p{L}\d])' . preg_quote($sigla, '/') . '(?![\p{L}\d])/u', $text)) {
                return $banca;
            }
        }

        return null;
    }

    private static function bareHost(string $host): string
    {
        return (string) preg_replace('/^www\d?\./', '', mb_strtolower($host));
    }
}
