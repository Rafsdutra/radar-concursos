<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

/**
 * Onde fica um concurso de órgão federal publicado no DOU.
 *
 * 1. O nome do órgão (hierarquia do DOU, "Ministério da Educação/Universidade Federal do Paraná/...")
 *    decide quando cita um estado, uma capital ou uma instituição conhecida: UF dele, ou outro estado (fora).
 * 2. Sem estado no nome: órgão de atuação local (universidade, instituto federal, hospital, tribunal
 *    regional...) fica na UF monitorada mais citada no texto ("Curitiba/PR"), ou fora se não citar
 *    nenhuma; órgão de atuação nacional (Banco Central, INSS...) é nacional.
 */
final class FederalUfLocator
{
    /** Ordem importa: "rio grande do sul" antes de "federal do rio grande", "mato grosso do sul" antes de "mato grosso". */
    private const array ESTADOS = [
        'rio grande do sul' => 'RS', 'rio grande do norte' => 'RN', 'mato grosso do sul' => 'MS', 'mato grosso' => 'MT',
        'santa catarina' => 'SC', 'catarinense' => 'SC', 'parana' => 'PR', 'paranaense' => 'PR', 'maranhao' => 'MA',
        'maranhense' => 'MA', 'sul-rio-grandense' => 'RS', 'gaucho' => 'RS',
        'acre' => 'AC', 'alagoas' => 'AL', 'amapa' => 'AP', 'amazonas' => 'AM', 'bahia' => 'BA', 'baiano' => 'BA',
        'ceara' => 'CE', 'distrito federal' => 'DF', 'brasilia' => 'DF', 'espirito santo' => 'ES', 'goias' => 'GO',
        'goiano' => 'GO', 'minas gerais' => 'MG', 'mineiro' => 'MG', 'do para' => 'PA', 'paraiba' => 'PB',
        'pernambuco' => 'PE', 'pernambucano' => 'PE', 'piaui' => 'PI', 'rio de janeiro' => 'RJ', 'fluminense' => 'RJ',
        'rondonia' => 'RO', 'roraima' => 'RR', 'sao paulo' => 'SP', 'sergipe' => 'SE', 'tocantins' => 'TO',
    ];

    /** Instituições federais de PR/SC/RS/MA cujo nome não cita o estado. */
    private const array INSTITUICOES = [
        'federal do rio grande' => 'RS', 'federal de pelotas' => 'RS', 'federal de santa maria' => 'RS',
        'federal do pampa' => 'RS', 'farroupilha' => 'RS', 'ciencias da saude de porto alegre' => 'RS',
        'hospital de clinicas de porto alegre' => 'RS', 'grupo hospitalar conceicao' => 'RS',
        'fronteira sul' => 'SC', 'integracao latino-americana' => 'PR', 'tecnologica federal' => 'PR',
        'trabalho da 4a regiao' => 'RS', 'trabalho da 9a regiao' => 'PR', 'trabalho da 12a regiao' => 'SC',
        'trabalho da 16a regiao' => 'MA', 'federal da 4a regiao' => 'RS',
    ];

    /**
     * Capitais no nome do órgão ("Empresa de Trens Urbanos de Porto Alegre S.A."). Só as de nome
     * inconfundível: Natal, Vitória, Palmas, Salvador, Boa Vista e Campo Grande também são palavras ou
     * nomes comuns e ficam de fora.
     */
    private const array CAPITAIS = [
        'porto alegre' => 'RS', 'curitiba' => 'PR', 'florianopolis' => 'SC', 'sao luis' => 'MA',
        'belo horizonte' => 'MG', 'recife' => 'PE', 'fortaleza' => 'CE', 'manaus' => 'AM', 'belem' => 'PA',
        'goiania' => 'GO', 'cuiaba' => 'MT', 'teresina' => 'PI', 'maceio' => 'AL', 'aracaju' => 'SE',
        'joao pessoa' => 'PB', 'porto velho' => 'RO', 'rio branco' => 'AC', 'macapa' => 'AP',
    ];

    private const string LOCAL = '/\b(universidade|instituto federal|centro federal|colegio|hospital|maternidade|campus'
        . '|tribunal regional|superintendencia|regional|seccao judiciaria|secao judiciaria|conselho regional|delegacia'
        . '|gerencia executiva|distrito sanitario|escola|faculdade|museu|parque nacional|reserva)\b/';

    private const string SIGLAS = 'ac|al|ap|am|ba|ce|df|es|go|ma|mt|ms|mg|pa|pb|pr|pe|pi|rj|rn|rs|ro|rr|sc|sp|se|to';

    /**
     * @param  list<string>  $monitored  UFs monitoradas (siglas)
     * @return array{uf: string|null, nacional: bool}|null  null = de outro estado (fora)
     */
    public static function locate(string $orgao, string $texto, array $monitored): ?array
    {
        $org = self::normalize($orgao);

        $fromName = self::ufInName($org);
        if ($fromName !== null) {
            return in_array($fromName, $monitored, true) ? ['uf' => $fromName, 'nacional' => false] : null;
        }

        $mentions = self::mentions(self::normalize($texto), $monitored);
        if (preg_match(self::LOCAL, $org) === 1) {
            if ($mentions === []) {
                return null;
            }
            arsort($mentions);

            return ['uf' => (string) array_key_first($mentions), 'nacional' => false];
        }

        return ['uf' => null, 'nacional' => true];
    }

    private static function ufInName(string $org): ?string
    {
        foreach (self::INSTITUICOES as $nome => $uf) {
            // "federal do rio grande" (FURG) não é "...do rio grande do norte/do sul".
            if (preg_match('/\b' . preg_quote($nome, '/') . '\b(?!\s+do\s+(?:sul|norte)\b)/', $org) === 1) {
                return $uf;
            }
        }
        foreach ([...self::ESTADOS, ...self::CAPITAIS] as $nome => $uf) {
            if (preg_match('/\b' . preg_quote($nome, '/') . '\b/', $org) === 1) {
                return $uf;
            }
        }

        return null;
    }

    /**
     * Citações de UF monitorada no texto: "Curitiba/PR", "Chapecó - SC", "(RS)" e nomes de estado.
     *
     * @param  list<string>  $monitored
     * @return array<string, int>
     */
    private static function mentions(string $texto, array $monitored): array
    {
        $count = [];
        if (preg_match_all('/(?:\/\s*|\s-\s)(' . self::SIGLAS . ')\b/', $texto, $m) > 0) {
            foreach ($m[1] as $sigla) {
                $uf = mb_strtoupper($sigla);
                if (in_array($uf, $monitored, true)) {
                    $count[$uf] = ($count[$uf] ?? 0) + 1;
                }
            }
        }
        foreach (self::ESTADOS as $nome => $uf) {
            if (in_array($uf, $monitored, true) && ($n = preg_match_all('/\b' . preg_quote($nome, '/') . '\b/', $texto)) > 0) {
                $count[$uf] = ($count[$uf] ?? 0) + $n;
            }
        }

        return $count;
    }

    private static function normalize(string $text): string
    {
        // "(RS)" → "/RS" (o normalizador remove parênteses); "4ª Região" → "4a regiao".
        return TextNormalizer::normalize((string) preg_replace('/\(\s*([A-Z]{2})\s*\)/', '/$1', $text));
    }
}
