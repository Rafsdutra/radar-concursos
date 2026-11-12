<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use App\Application\Collection\DTO\RawCargo;
use App\Domain\Normalization\EscolaridadeParser;
use App\Domain\Normalization\MoneyParser;
use App\Domain\Normalization\SalaryInfo;
use App\Domain\Normalization\TextNormalizer;

/**
 * Quadro de cargos no formato da Objetiva (e de bancas com o mesmo modelo), extraído com
 * `pdftotext -layout`:
 *
 *   Cargo Público | Escolaridade e condições | CHS | Vagas | LAC LPcD | Valor inicial R$ | Taxa R$
 *   Agente Administrativo   Ensino Médio completo   40h   01+CR   01   -   1.916,17   120,00
 *
 * A linha "âncora" de cada cargo tem a carga horária ("40h") e termina com dois valores (vencimento e
 * taxa, sem "R$"). O nome pode quebrar em várias linhas (acima e abaixo da âncora, conforme o
 * alinhamento vertical da célula), vir colado aos requisitos com um só espaço e dividir a linha
 * com sub-linhas de lotação ("ESF Centro", "Microárea 02"). Conservador: o que não for
 * reconhecido fica de fora (e o concurso segue para a revisão).
 */
final class ChsTableParser
{
    /**
     * Linha do cargo: a última carga horária ("40h") e, no fim, o vencimento, a taxa (opcional) e o
     * grupo de prova (opcional, "G01").
     */
    private const string ANCHOR = '/^.*(?<!\S)(\d{1,2})\s?h(?!\S).*?(?<![\d.,])(\d{1,3}(?:\.\d{3})*,\d{2})(?:\s+(\d{1,3}(?:\.\d{3})*,\d{2}))?(?:\s+[A-Z]\d{1,2})?(?:\s*\(\d+\))?\s*$/u';

    private const string CHS = '/(?<!\S)\d{1,2}\s?h(?!\S)/u';

    /** Início típico da célula de requisitos. */
    private const string REQUISITO = '(?:[a-z]\)\s*)?(?:Ensino|Ter\s+conclu|Formação|Curso|Possuir|Nível|Escolaridade|Graduação|Bacharel|Licenciatura|Habilitação|Diploma|Certificado|Conclusão|Alfabetizad|Superior\s+completo|Médio\s+completo|Fundamental\s+completo)';

    /** Sub-linhas de lotação que dividem a célula do nome. */
    private const string LOTACAO = '/\s*(?:\bESF\b|\bUBS\b|\bMicro[áa]rea\b|\bUnidade\s+de\s+Sa[úu]de\b).*$/u';

    private const string VAGAS = '/^(?:(\d{1,4})\s*(?:\+\s*)?)?(c\.?\s?r\.?)?$/iu';

    private const string CONNECTOR_END = '/(?:\s|^)(?:de|da|do|das|dos|e|em|às|aos|a|o|para|com|na|no|-)$/iu';

    private const int RADIUS = 8;

    private const int NAME_MAX_COL = 6;

    /** @var list<string> */
    private array $lines = [];

    /** @var array<int, true> */
    private array $barriers = [];

    /** @var list<int> */
    private array $fees = [];

    /**
     * @param  list<string>  $lines
     * @return list<RawCargo>
     */
    public function parse(array $lines): array
    {
        // OCR/fonte trocando zero por "O" nos valores ("2.031,O4").
        // e vírgula como separador de milhar ("1,737,55").
        $this->lines = array_map(static fn(string $l) => (string) preg_replace(
            ['/(?<=\d[.,]|\d[.,]\d)O(?=\d|\s|$)/u', '/(?<![\d.,])(\d{1,3}),(\d{3}),(\d{2})(?![\d,])/u'],
            ['0', '$1.$2,$3'],
            $l,
        ), $lines);
        $this->fees = [];
        $anchors = [];
        $this->barriers = [];
        foreach ($this->lines as $i => $line) {
            if (preg_match(self::ANCHOR, $line) && $this->inTableContext($i)) {
                $anchors[] = $i;
            } elseif ($this->isBarrier($line)) {
                $this->barriers[$i] = true;
            }
        }
        if ($anchors === []) {
            return [];
        }

        $names = $this->assignNames($anchors);
        $cargos = [];
        $seen = [];
        foreach ($anchors as $a) {
            $cargo = $this->row($a, $names[$a] ?? []);
            if ($cargo === null) {
                continue;
            }
            $key = TextNormalizer::normalize($cargo->nome);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $cargos[] = $cargo;
            }
        }

        return $cargos;
    }

    /** @return list<int> taxas de inscrição lidas nas linhas do quadro, em centavos */
    public function fees(): array
    {
        return $this->fees;
    }

    /** Cabeçalho com a coluna CHS (carga horária semanal) e a taxa de inscrição pouco acima. */
    private function inTableContext(int $i): bool
    {
        $from = max(0, $i - 250);
        $window = TextNormalizer::normalize(implode(' ', array_slice($this->lines, $from, $i - $from + 1)));

        return (bool) preg_match('/\bchs?\b|carga horaria/', $window)
            && (bool) preg_match('/inscric|vencimento|subsidio|remuneracao|salario|valor inicial/', $window)
            && (bool) preg_match('/\b(cargo|funcao|emprego)/', $window);
    }

    /** Linhas que delimitam o quadro: cabeçalho, rodapé de página, notas e parágrafos. */
    private function isBarrier(string $line): bool
    {
        $n = TextNormalizer::normalize($line);
        if ($n === '') {
            return false;
        }
        if (preg_match('/\b(chs?|lac|lpcd|univ|vagas a|taxa de|cargo publico|funcao publica|emprego publico|referencias|objetiva instituto|cnpj|seriedade e etica|estado d[oe] |municipio de |concurso publico n|processo seletivo|realizacao:|pag\. \d|de experiencia|credibilidade)\b/', $n)) {
            return true;
        }
        $segs = self::segments($line);

        return $segs !== [] && $segs[0]['col'] <= self::NAME_MAX_COL
            && (str_ends_with(trim($segs[0]['text']), ':') || mb_strlen($segs[0]['text']) > 70);
    }

    /**
     * Distribui as linhas de nome entre as âncoras vizinhas: cada uma vai para a âncora mais
     * próxima (empate fica com a de cima), salvo quando continua o nome de cima ("Comunitário de" /
     * "Saúde") ou começa em minúscula ("de Saúde"). Não atravessa barreiras.
     *
     * @param  list<int>  $anchors
     * @return array<int, list<string>>
     */
    private function assignNames(array $anchors): array
    {
        $names = [];
        $previousName = [];   // último trecho de nome atribuído a cada âncora
        $isAnchor = array_flip($anchors);
        foreach ($anchors as $a) {
            $own = $this->nameCell($a, $this->requisitoCol($a));
            if ($own !== '') {
                $names[$a][] = [0, $own];
                $previousName[$a] = $own;
            }
        }

        // Linhas de nome sem âncora: procura a âncora acima e abaixo (sem cruzar barreira).
        foreach (array_keys($this->lines) as $j) {
            if (isset($isAnchor[$j]) || isset($this->barriers[$j])) {
                continue;
            }
            $up = $this->nearestAnchor($j, -1, $isAnchor);
            $down = $this->nearestAnchor($j, 1, $isAnchor);
            if ($up === null && $down === null) {
                continue;
            }
            $name = $this->nameCell($j, $this->requisitoCol($up ?? $down ?? $j));
            if ($name === '') {
                continue;
            }
            $continues = $up !== null && (
                preg_match('/^[\p{Ll}(]/u', $name) === 1
                || (isset($previousName[$up]) && preg_match(self::CONNECTOR_END, $previousName[$up]) === 1)
                // Emendada às linhas de nome de cima e a âncora de baixo já tem nome próprio.
                || ($down !== null && isset($names[$down]) && $this->nameRunReaches($up, $j))
            );
            $target = match (true) {
                $up === null => $down,
                $down === null => $up,
                $continues => $up,
                default => ($j - $up) <= ($down - $j) ? $up : $down,
            };
            $names[$target][] = [$j - $target, $name];
            if ($target === $up) {
                $previousName[$up] = $name;
            }
        }

        $out = [];
        foreach ($names as $a => $parts) {
            usort($parts, static fn(array $x, array $y) => $x[0] <=> $y[0]);
            $out[$a] = array_column($parts, 1);
        }

        return $out;
    }

    /** Todas as linhas entre a âncora e $j têm texto na coluna do nome (nome contínuo). */
    private function nameRunReaches(int $anchor, int $j): bool
    {
        for ($k = $anchor + 1; $k < $j; $k++) {
            if (trim($this->lines[$k]) !== '' && $this->nameCell($k, $this->requisitoCol($anchor)) === '') {
                return false;
            }
        }

        return true;
    }

    /** @param  array<int, int>  $isAnchor */
    private function nearestAnchor(int $j, int $step, array $isAnchor): ?int
    {
        for ($k = $j + $step, $n = 0; $n < self::RADIUS && isset($this->lines[$k]); $k += $step, $n++) {
            if (isset($this->barriers[$k])) {
                return null;
            }
            if (isset($isAnchor[$k])) {
                return $k;
            }
        }

        return null;
    }

    /**
     * Coluna onde começa a célula de requisitos perto da âncora (a menor entre as células que
     * começam com "Ensino...", "Ter concluído..." etc.). Sem nenhuma: a coluna da CHS.
     */
    private function requisitoCol(int $a): int
    {
        $min = null;
        for ($j = max(0, $a - self::RADIUS); $j <= $a + self::RADIUS && isset($this->lines[$j]); $j++) {
            foreach (self::segments($this->lines[$j]) as $s) {
                if ($s['col'] > self::NAME_MAX_COL && preg_match('/^' . self::REQUISITO . '/u', $s['text'])) {
                    $min = $min === null ? $s['col'] : min($min, $s['col']);
                }
            }
        }
        if ($min !== null) {
            return $min;
        }
        // Requisitos colados ao nome em todas as linhas: a segunda célula de texto mais à esquerda.
        for ($j = max(0, $a - 2); $j <= $a + 2 && isset($this->lines[$j]); $j++) {
            foreach (array_slice(self::segments($this->lines[$j]), 1) as $s) {
                if ($s['col'] > self::NAME_MAX_COL && preg_match('/^\p{L}/u', $s['text'])) {
                    $min = $min === null ? $s['col'] : min($min, $s['col']);
                }
            }
        }
        if ($min !== null) {
            return $min;
        }
        preg_match(self::CHS, $this->lines[$a], $m, PREG_OFFSET_CAPTURE);

        return isset($m[0]) ? mb_strlen(substr($this->lines[$a], 0, $m[0][1])) : PHP_INT_MAX;
    }

    /** Texto da célula do nome numa linha (primeira célula, à esquerda dos requisitos). */
    private function nameCell(int $j, int $reqCol): string
    {
        $segs = self::segments($this->lines[$j]);
        if ($segs === [] || $segs[0]['col'] > self::NAME_MAX_COL || $segs[0]['col'] >= $reqCol) {
            return '';
        }
        // Texto justificado ("Tecnólogo     em     Gestão"): junta as células próximas antes dos requisitos.
        $text = $segs[0]['text'];
        $end = $segs[0]['col'] + mb_strlen($text);
        foreach (array_slice($segs, 1) as $s) {
            $crosses = $s['col'] + mb_strlen($s['text']) > $reqCol + 2;
            if ($s['col'] >= $reqCol || $s['col'] - $end > 6
                || ($crosses && ! preg_match('/\s' . self::REQUISITO . '/u', $s['text']))) {
                break;
            }
            $text .= ' ' . $s['text'];
            $end = $s['col'] + mb_strlen($s['text']);
        }
        // Nome colado aos requisitos com um só espaço: corta no início dos requisitos.
        if ($segs[0]['col'] + mb_strlen($text) > $reqCol
            && preg_match('/\s(?=' . self::REQUISITO . ')/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            $text = substr($text, 0, $m[0][1]);
        }
        $text = trim((string) preg_replace(self::LOTACAO, '', $text));
        if ($text === '' || preg_match('/\p{L}{2}/u', $text) !== 1 || preg_match(self::VAGAS, $text)) {
            return '';
        }

        return $text;
    }

    /** @param  list<string>  $nameParts */
    private function row(int $a, array $nameParts): ?RawCargo
    {
        $nome = self::cleanName(implode(' ', $nameParts));
        if (mb_strlen($nome) < 3 || ! preg_match('/\p{L}{3}/u', $nome)) {
            return null;
        }

        $line = $this->lines[$a];
        preg_match(self::ANCHOR, $line, $m, PREG_OFFSET_CAPTURE);
        $chsCol = mb_strlen(substr($line, 0, $m[1][1] ?? 0));
        $salario = MoneyParser::toCentavos($m[2][0] ?? '');
        $taxa = MoneyParser::toCentavos($m[3][0] ?? '');
        if ($taxa !== null && $taxa > 0 && $taxa <= 100000) {
            $this->fees[] = $taxa;
        }

        // Vagas: primeira célula depois da CHS; somam-se as sub-linhas de lotação logo abaixo/acima.
        [$vagas, $cr] = self::vagas(mb_substr($line, $chsCol));
        foreach ($this->subRows($a) as $sub) {
            [$v, $c] = self::vagas($sub);
            $vagas = $v === null ? $vagas : ($vagas ?? 0) + $v;
            $cr = $cr || $c;
        }

        $reqCol = $this->requisitoCol($a);
        // "Ensino Médio completo e habilitação de Técnico em ..." sai como técnico (o parser prioriza).
        $escolaridade = EscolaridadeParser::parse($this->requisitoText($a, $reqCol, $chsCol))
            ?? EscolaridadeParser::inferFromCargo($nome);

        return new RawCargo(
            nome: $nome,
            vagas: $vagas,
            cadastroReserva: $cr,
            escolaridade: $escolaridade,
            salario: $salario === null ? null : new SalaryInfo(base: $salario, text: 'R$ ' . $m[2][0]),
            jornada: $m[1][0] . 'h',
        );
    }

    /**
     * Sub-linhas da mesma célula (lotações com as próprias vagas, sem valor): o trecho à direita da CHS.
     *
     * @return list<string>
     */
    private function subRows(int $a): array
    {
        $out = [];
        foreach ([-1, 1] as $step) {
            for ($k = $a + $step, $n = 0; $n < self::RADIUS && isset($this->lines[$k]); $k += $step, $n++) {
                $l = $this->lines[$k];
                if (isset($this->barriers[$k]) || preg_match(self::ANCHOR, $l)) {
                    break;
                }
                if (preg_match('/(?<!\S)(?:\d{1,3}\s*\+\s*)?CR(?!\S)/u', $l, $cr, PREG_OFFSET_CAPTURE)) {
                    $out[] = substr($l, $cr[0][1]);
                }
            }
        }

        return $out;
    }

    /** @return array{0: int|null, 1: bool} */
    private static function vagas(string $cells): array
    {
        foreach (self::segments($cells) as $s) {
            foreach (preg_split('/\s+/u', $s['text']) ?: [] as $token) {
                if (preg_match(self::CHS, $token) || preg_match('/^\(\d+\)$/', $token)) {   // CHS e notas "(12)"
                    continue;
                }
                if ($token !== '' && preg_match(self::VAGAS, $token, $v)) {
                    $numero = $v[1] ?? '';

                    return [$numero === '' ? null : (int) $numero, ($v[2] ?? '') !== ''];
                }

                return [null, false];
            }
        }

        return [null, false];
    }

    /** Requisitos da linha âncora e das vizinhas que não são de outra âncora. */
    private function requisitoText(int $a, int $reqCol, int $chsCol): string
    {
        // Linhas da mesma célula: até a próxima âncora/barreira, para cima e para baixo.
        $lo = $a;
        while ($lo > max(0, $a - self::RADIUS) && ! isset($this->barriers[$lo - 1]) && ! preg_match(self::ANCHOR, $this->lines[$lo - 1])) {
            $lo--;
        }
        $hi = $a;
        while ($hi < $a + self::RADIUS && isset($this->lines[$hi + 1]) && ! isset($this->barriers[$hi + 1]) && ! preg_match(self::ANCHOR, $this->lines[$hi + 1])) {
            $hi++;
        }

        $portion = [];
        for ($k = $lo; $k <= $hi; $k++) {
            if ($k === $a) {
                $own = mb_substr($this->lines[$a], 0, $chsCol);
                // Requisito colado ao nome começa antes da coluna; senão, lê a partir dela.
                $glued = preg_match('/' . self::REQUISITO . '.*/u', $own, $m, PREG_OFFSET_CAPTURE)
                    && mb_strlen(substr($own, 0, $m[0][1])) < $reqCol;
                $portion[$k] = $glued ? trim($m[0][0]) : trim(mb_substr($own, max(0, $reqCol - 1)));
            } else {
                $portion[$k] = trim((string) preg_replace('/(?<!\S)\d{1,2}\s?h(?!\S).*$/u', '', mb_substr($this->lines[$k], max(0, $reqCol - 1))));
            }
        }

        // A célula começa na linha "Ensino...", "Ter concluído..." mais próxima da âncora (empate: a de cima).
        $start = null;
        foreach ($portion as $k => $text) {
            if (preg_match('/^' . self::REQUISITO . '/u', $text) && ($start === null || abs($k - $a) < abs($start - $a))) {
                $start = $k;
            }
        }
        if ($start === null) {
            return implode(' ', $portion);
        }
        $cell = [$portion[$start]];
        // Segue até a próxima célula ("Ensino ..." que não continua a frase de cima: "..., Ensino / Superior completo").
        for ($k = $start + 1; $k <= $hi; $k++) {
            if (preg_match('/^' . self::REQUISITO . '/u', $portion[$k])
                && ! preg_match('/(?:[,;]|\b(?:e|ou|de|em|Ensino|Nível))$/u', $portion[$k - 1])) {
                break;
            }
            $cell[] = $portion[$k];
        }

        return implode(' ', $cell);
    }

    private static function cleanName(string $name): string
    {
        $name = (string) preg_replace('/\s*\(\d+\)/u', '', $name);   // notas "(7)"
        $name = (string) preg_replace('/\s+/u', ' ', $name);
        $name = (string) preg_replace('/(\p{L})- (\p{Lu})/u', '$1-$2', $name);

        return trim($name, " \t-–*");
    }

    /** @return list<array{text: string, col: int}> */
    private static function segments(string $line): array
    {
        preg_match_all('/\S+(?: \S+)*/u', $line, $m, PREG_OFFSET_CAPTURE);
        $out = [];
        foreach ($m[0] as [$text, $offset]) {
            $out[] = ['text' => $text, 'col' => mb_strlen(substr($line, 0, $offset))];
        }

        return $out;
    }
}
