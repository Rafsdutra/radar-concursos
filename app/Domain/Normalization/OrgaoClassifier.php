<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

use App\Domain\Enums\Esfera;
use App\Domain\Enums\Poder;

/**
 * Normaliza nomes de órgãos e infere esfera e poder.
 */
final class OrgaoClassifier
{
    private const string FEDERAL = '/\b(federal|uniao|ibge|inss|cgu|agu|mpu|dpu|ebserh|correios|petrobras|caixa economica|banco do brasil'
        . '|receita|prf|pf|trf\d*|trt\d*|tre|tse|tst|stj|stf|stm|senado|camara dos deputados|ministerio (da|do|das|dos)'
        . '|instituto federal|if[a-z]{1,4}|universidade federal|uf[a-z]{1,4}|unila|utfpr|unipampa|exercito|marinha|aeronautica'
        . '|anvisa|anatel|aneel|anp|antt|ibama|icmbio|incra|funai|fiocruz|capes|cnpq|bacen|banco central|cvm|susep|abin|dnit'
        . '|serpro|dataprev|embrapa|conab|funasa|iphan|inep|fnde)\b/';

    private const string ESTADUAL = '/\b(estado|estadual|governo do|secretaria de estado|tribunal de justica|tj[a-z]{2}|tce|tribunal de contas do estado'
        . '|assembleia legislativa|alep|alesc|alrs|alema|policia militar|policia civil|pm[a-z]{2}|pc[a-z]{2}|corpo de bombeiros'
        . '|detran|seduc|sesa|sefaz|sesp|sejus|depen|iapen|ministerio publico do estado|mp[a-z]{2}|defensoria publica do estado'
        . '|dpe[a-z]{0,2}|udesc|uergs|uema|uemasul|uel|uem|uepg|unioeste|unicentro|uenp|unespar|celepar|sanepar|copel|casan|celesc'
        . '|corsan|caema|procergs|ciasc|prodemge|cohapar|emater|epagri|iapar|idr)\b/';

    private const string MUNICIPAL = '/\b(prefeitura|municipio|municipal|camara de|camara municipal|saae|samae|semae|consorcio'
        . '|instituto de previdencia|fundo de previdencia|autarquia municipal|guarda municipal)\b/';

    /**
     * Nome canônico para comparação/deduplicação:
     * "PMC - Prefeitura de Curitiba" → "prefeitura de curitiba";
     * "Prefeitura Municipal de São José dos Pinhais - PR" → "prefeitura de sao jose dos pinhais".
     */
    public static function canonical(string $nome): string
    {
        $t = TextNormalizer::normalize($nome);

        // Remove sigla inicial ("pmc - ", "ifpr - ")
        $t = (string) preg_replace('/^[a-z0-9]{2,10}\s+-\s+(?=\S)/', '', $t);
        // Remove UF no fim (" - pr", " pr", "/pr", " (pr)")
        $t = (string) preg_replace('/\s*[-\/(]?\s*\b(ac|al|ap|am|ba|ce|df|es|go|ma|mt|ms|mg|pa|pb|pr|pe|pi|rj|rn|rs|ro|rr|sc|sp|se|to)\)?$/', '', $t);

        $t = str_replace(
            ['prefeitura municipal de ', 'prefeitura municipal do ', 'prefeitura municipal da ', 'camara municipal de ', 'camara de vereadores de '],
            ['prefeitura de ', 'prefeitura de ', 'prefeitura de ', 'camara de ', 'camara de '],
            $t,
        );
        $t = (string) preg_replace('/^prefeitura (do|da) /', 'prefeitura de ', $t);
        // "Município de Novo Xingu" (como as bancas chamam) é a prefeitura.
        $t = (string) preg_replace('/^municipio (de|do|da) /', 'prefeitura de ', $t);
        // "Prefeitura do Município de Curitibanos"
        $t = (string) preg_replace('/^prefeitura de municipio (de|do|da) /', 'prefeitura de ', $t);
        $t = (string) preg_replace('/^camara (do|da) /', 'camara de ', $t);

        return trim($t);
    }

    /**
     * Partes de um nome canônico de prefeitura/câmara: "prefeitura de esteio" → ['prefeitura', 'esteio'].
     * Null para os demais órgãos (autarquias, tribunais...), em que o nome não termina num lugar.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function municipalParts(string $key): ?array
    {
        return preg_match('/^(prefeitura|camara) de (.+)$/', $key, $m) === 1 ? [$m[1], $m[2]] : null;
    }

    /** Nome de exibição: remove a sigla inicial e a UF do fim, mantendo acentos. */
    public static function displayName(string $nome): string
    {
        $n = trim((string) preg_replace('/\s+/', ' ', $nome));
        $n = (string) preg_replace('/^[A-Z0-9]{2,10}\s+-\s+(?=\S)/u', '', $n);
        $n = (string) preg_replace('/\s*[-\/(]\s*(AC|AL|AP|AM|BA|CE|DF|ES|GO|MA|MT|MS|MG|PA|PB|PR|PE|PI|RJ|RN|RS|RO|RR|SC|SP|SE|TO)\)?$/u', '', $n);

        return trim($n);
    }

    public static function esfera(string $nome): ?Esfera
    {
        $t = TextNormalizer::normalize($nome);

        return match (true) {
            (bool) preg_match(self::MUNICIPAL, $t) => Esfera::Municipal,
            (bool) preg_match(self::FEDERAL, $t) => Esfera::Federal,
            (bool) preg_match(self::ESTADUAL, $t) => Esfera::Estadual,
            default => null,
        };
    }

    public static function poder(string $nome): Poder
    {
        $t = TextNormalizer::normalize($nome);

        return match (true) {
            (bool) preg_match('/tribunal de contas|\btce\b|\btcm\b/', $t) => Poder::TribunalDeContas,
            (bool) preg_match('/ministerio publico|\bmp[a-z]{0,2}\b|\bmpu\b/', $t) => Poder::MinisterioPublico,
            (bool) preg_match('/defensoria/', $t) => Poder::DefensoriaPublica,
            (bool) preg_match('/tribunal|\btj[a-z]{2}\b|\btr[fte]\d*\b|justica (federal|do trabalho|eleitoral)|\bst[fjm]\b|\btse\b|\btst\b/', $t) => Poder::Judiciario,
            (bool) preg_match('/camara|assembleia|senado|\bale[a-z]{1,3}\b/', $t) => Poder::Legislativo,
            default => Poder::Executivo,
        };
    }

    /** "Prefeitura de Quedas do Iguaçu" → "Quedas do Iguaçu" (para achar o município). */
    public static function municipioFromNome(string $nome): ?string
    {
        $n = self::displayName($nome);
        if (preg_match('/^(?:prefeitura|c[âa]mara|munic[íi]pio|saae|samae|semae)(?:\s+municipal)?(?:\s+de\s+vereadores)?\s+(?:de|do|da|dos|das)\s+(.+)$/iu', $n, $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
