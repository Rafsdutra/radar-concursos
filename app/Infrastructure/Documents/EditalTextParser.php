<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Contracts\EditalParser;
use App\Application\Documents\EditalData;
use App\Domain\Enums\Escolaridade;
use App\Domain\Normalization\EscolaridadeParser;
use App\Domain\Normalization\MoneyParser;
use App\Domain\Normalization\PtDateParser;
use App\Domain\Normalization\SalaryInfo;
use App\Domain\Normalization\TextNormalizer;
use Carbon\CarbonImmutable;

/**
 * Leitura por regras do texto de um edital extraído com `pdftotext -layout`.
 *
 * Quadro de cargos: cada linha do quadro termina com o vencimento ("R$ 3.490,67"). As células
 * de várias linhas (nome do cargo, escolaridade, "1 + C.R.") ficam nas linhas vizinhas e são
 * atribuídas à linha de vencimento mais próxima, pela coluna. Conservador: o que não for
 * reconhecido fica vazio (e o concurso segue para a revisão/LLM).
 */
final class EditalTextParser implements EditalParser
{
    private const string MONEY_END = '/R\$\s*(\d{1,3}(?:\.\d{3})*,\d{2})\s*\**\s*$/u';

    private const string ROW_NUMBER = '/^\s{0,6}(\d{1,3})(?=\s|$)/u';

    private const string LEVEL_HEADER = '/^\s*(?:cargos?\s+de\s+)?(?:n[ií]vel|escolaridade)(?:\s+escolar)?(?:\s+m[ií]nim[oa])?\s*:?\s*(fundamental|m[ée]dio|t[ée]cnico|superior)/iu';

    private const string VAGAS = '/^(?:(\d{1,4})\s*(?:\+\s*)?)?(c\.?\s?r\.?|cadastro\s+(?:de\s+)?reserva)?\s*\**$/iu';

    private const string KNOWN_CELL = '/^(?:objetivas?|e\s+objetivas?|pr[áa]ticas?|e\s+pr[áa]ticas?|t[íi]tulos|e\s+t[íi]tulos|ensino|completo|incompleto|'
        . 'fundamental|m[ée]dio|t[ée]cnico|superior|ensino\s+(?:fundamental|m[ée]dio|t[ée]cnico|superior)(?:\s+completo)?|'
        . 'n[íi]vel\s+\S+|\d{1,2}\s?h(?:oras)?(?:\s+semanais)?|r\$.*|\d{1,3}(?:\.\d{3})*,\d{2})$/iu';

    /** Linha de nota de rodapé de quadro: começa com "*", "*¹", "**"… */
    private const string FOOTNOTE_LINE = '/^\s{0,4}\*+[¹²³⁴⁵⁶⁷⁸⁹⁰\d]*\s*\p{L}/u';

    /** Marca de nota colada ao nome ("Arquiteto*¹", "Contador*²", "Procurador*"). */
    private const string FOOTNOTE_MARK = '/\s*\*+[¹²³⁴⁵⁶⁷⁸⁹⁰]*|[¹²³⁴⁵⁶⁷⁸⁹⁰]+/u';

    /** Preposição que o texto justificado separa do resto do nome ("Técnico     em", "de 02 + C.R."). */
    private const string CONNECTOR = '/^(de|da|do|das|dos|em|e)$/iu';

    private const int NEIGHBOR_LINES = 2;

    private const int TABLE_CONTEXT_LINES = 250;

    /** @var list<string> */
    private array $lines = [];

    public function parse(string $text, CarbonImmutable $reference): EditalData
    {
        $this->lines = explode("\n", str_replace(["\r\n", "\r", "\f"], "\n", $text));

        // Quadro com coluna CHS (modelo da Objetiva); sem ele, o quadro com "R$" no fim da linha.
        $chs = new ChsTableParser();
        $cargos = $chs->parse($this->lines);
        if ($cargos === []) {
            $cargos = $this->cargos();
        }
        [$inicio, $fim] = $this->inscricoes($reference);
        [$taxaMin, $taxaMax] = $this->taxa();
        if ($taxaMin === null && $chs->fees() !== []) {
            [$taxaMin, $taxaMax] = [min($chs->fees()), max($chs->fees())];
        }

        $levels = [];
        foreach ($cargos as $c) {
            if ($c->escolaridade !== null) {
                $levels[$c->escolaridade->value] = $c->escolaridade;
            }
        }

        return new EditalData(
            cargos: $cargos,
            inscricaoInicio: $inicio,
            inscricaoFim: $fim,
            dataProva: $this->prova($reference),
            taxaMin: $taxaMin,
            taxaMax: $taxaMax,
            numeroEdital: $this->numeroEdital(),
            escolaridades: array_values($levels),
        );
    }

    // --------------------------------------------------------------- cargos

    /** @return list<RawCargo> */
    private function cargos(): array
    {
        $anchors = [];
        $headers = [];
        $footnotes = [];
        foreach ($this->lines as $i => $line) {
            if (mb_strlen(trim($line)) < 80 && preg_match(self::LEVEL_HEADER, $line, $m)) {
                $headers[$i] = EscolaridadeParser::parse($m[1]);

                continue;
            }
            // Rodapé do quadro ("* LEI Nº 9.735…", "*¹ Lei…"): não é continuação do nome do último cargo.
            if (preg_match(self::FOOTNOTE_LINE, $line)) {
                $footnotes[] = $i;

                continue;
            }
            if (preg_match(self::MONEY_END, $line) && $this->isRow($line) && $this->inTableContext($i)) {
                $anchors[] = $i;
            }
        }
        if ($anchors === []) {
            return [];
        }

        $owner = $this->assignNeighbors($anchors, [...array_keys($headers), ...$footnotes]);
        $cargos = [];
        $seen = [];
        $level = null;
        $headerKeys = array_keys($headers);

        foreach ($anchors as $a) {
            foreach ($headerKeys as $h) {
                if ($h < $a) {
                    $level = $headers[$h];
                }
            }
            $cargo = $this->row($a, $owner[$a] ?? [], $level);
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

    private function isRow(string $line): bool
    {
        if (preg_match(self::ROW_NUMBER, $line)) {
            return true;
        }
        // Sem número: primeira célula é texto (nome do cargo) e há pelo menos 3 colunas.
        $segs = self::segments($line);

        return count($segs) >= 3 && $segs[0]['col'] <= 6 && preg_match('/^\p{L}/u', $segs[0]['text']) === 1
            && ! preg_match('/^(?:[a-z]\)|item|taxa|valor)/iu', $segs[0]['text']);
    }

    /** O quadro de cargos tem cabeçalho com "cargo" e "vencimento/remuneração/salário" pouco acima. */
    private function inTableContext(int $i): bool
    {
        $from = max(0, $i - self::TABLE_CONTEXT_LINES);
        $window = TextNormalizer::normalize(implode(' ', array_slice($this->lines, $from, $i - $from + 1)));

        return str_contains($window, 'cargo') && (bool) preg_match('/vencimento|remuneracao|salario|subsidio/', $window);
    }

    /**
     * Cada linha que não é âncora vai para a âncora mais próxima (até N linhas de distância).
     *
     * @param  list<int>  $anchors
     * @param  list<int>  $barriers  linhas de cabeçalho de nível (não pertencem a nenhuma linha)
     * @return array<int, list<int>>
     */
    private function assignNeighbors(array $anchors, array $barriers): array
    {
        $isAnchor = array_flip($anchors);
        $isBarrier = array_flip($barriers);
        // Linha com o nome na própria linha numerada: uma linha solta logo acima dela é do cargo anterior.
        $inlineName = [];
        foreach ($anchors as $a) {
            $segs = self::segments($this->lines[$a]);
            $first = $segs[0]['text'] ?? '';
            if (preg_match('/^\d{1,3}\s+(.+)$/u', $first, $m)) {
                $first = $m[1];
            } elseif (preg_match('/^\d{1,3}$/', $first)) {
                $first = $segs[1]['text'] ?? '';
            }
            $inlineName[$a] = self::isNameCell($first);
        }
        $owner = [];
        foreach ($anchors as $a) {
            for ($j = $a - self::NEIGHBOR_LINES; $j <= $a + self::NEIGHBOR_LINES; $j++) {
                if ($j === $a || ! isset($this->lines[$j]) || isset($isAnchor[$j]) || isset($isBarrier[$j])) {
                    continue;
                }
                // Não atravessa outra âncora nem um cabeçalho.
                [$lo, $hi] = $j < $a ? [$j + 1, $a - 1] : [$a + 1, $j - 1];
                $between = $lo <= $hi ? range($lo, $hi) : [];
                if (array_filter($between, static fn(int $k) => isset($isAnchor[$k]) || isset($isBarrier[$k])) !== []) {
                    continue;
                }
                $nearest = null;
                // Termina em preposição ("Técnico      em"): o nome continua na linha de baixo.
                $continuesBelow = preg_match('/\s(?:de|da|do|das|dos|em|e)\s*$/iu', $this->lines[$j]) === 1;
                foreach ($anchors as $b) {
                    // Empate: em geral o nome centralizado começa acima da linha numerada (vai para baixo),
                    // a não ser que a linha de baixo já traga o nome dela.
                    $tieGoesDown = abs($b - $j) === abs((int) $nearest - $j) && $b > $nearest && (! $inlineName[$b] || $continuesBelow);
                    if ($nearest === null || abs($b - $j) < abs($nearest - $j) || $tieGoesDown) {
                        $nearest = $b;
                    }
                }
                if ($nearest === $a) {
                    $owner[$a][] = $j;
                }
            }
        }

        return $owner;
    }

    /** @param  list<int>  $neighbors */
    private function row(int $a, array $neighbors, ?Escolaridade $sectionLevel): ?RawCargo
    {
        $segs = self::segments($this->lines[$a]);
        // Número da linha, às vezes colado ao nome ("01 Eletricista").
        if ($segs !== [] && preg_match('/^(\d{1,3})(?:\s+(.*))?$/u', $segs[0]['text'], $m)) {
            if (($m[2] ?? '') === '') {
                array_shift($segs);
            } else {
                $offset = mb_strlen($m[1]) + 1;
                $segs[0] = ['text' => $m[2], 'col' => $segs[0]['col'] + $offset];
            }
        }
        if ($segs === []) {
            return null;
        }

        $nameParts = [];
        $limit = $segs[0]['col'];
        if (self::isNameCell($segs[0]['text'])) {
            $nameParts[] = [0, $segs[0]['col'], $segs[0]['text']];
            $limit = $segs[1]['col'] ?? PHP_INT_MAX;
        }

        $others = [];
        foreach (array_slice($segs, $nameParts === [] ? 0 : 1) as $s) {
            // "de 02 + C.R.": a preposição do nome justificado colou na célula de vagas.
            if (preg_match('/^(de|da|do|das|dos|em|e)\s+(.+)$/iu', $s['text'], $c) && preg_match(self::VAGAS, $c[2])) {
                $nameParts[] = [0, $s['col'], $c[1]];
                $others[] = ['text' => $c[2], 'col' => $s['col'] + mb_strlen($c[1]) + 1];

                continue;
            }
            $others[] = $s;
        }
        foreach ($neighbors as $j) {
            foreach (self::segments($this->lines[$j]) as $s) {
                $t = trim($s['text']);
                $inNameColumn = $s['col'] < $limit
                    // Na coluna do nome, "Técnico" é parte do nome, não a escolaridade.
                    && (self::isNameCell($t) || ($s['col'] <= 8 && preg_match('/^\p{L}/u', $t) === 1 && ! preg_match(self::VAGAS, $t)));
                // Preposição solta no fim da coluna do nome ("Técnico                    em").
                $connector = $s['col'] <= $limit + 2 && preg_match(self::CONNECTOR, $t) === 1;
                if ($inNameColumn || $connector) {
                    $nameParts[] = [$j - $a, $s['col'], $s['text']];
                } else {
                    $others[] = $s;
                }
            }
        }
        usort($nameParts, static fn(array $x, array $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]);
        $nome = self::cleanName(implode(' ', array_column($nameParts, 2)));
        if (mb_strlen($nome) < 3 || ! preg_match('/\p{L}{3}/u', $nome)) {
            return null;
        }

        $vagas = null;
        $cr = false;
        $jornada = null;
        $levelText = [];
        foreach ($others as $s) {
            $t = trim($s['text']);
            if ($t === '') {
                continue;
            }
            if ($vagas === null && ! $cr && preg_match(self::VAGAS, $t, $v)) {
                $vagas = isset($v[1]) && $v[1] !== '' ? (int) $v[1] : null;
                $cr = isset($v[2]) && trim($v[2]) !== '';

                continue;
            }
            if ($jornada === null && preg_match('/^(\d{1,2})\s?h(?:s|oras)?\b/iu', $t, $h)) {
                $jornada = $h[1] . 'h';

                continue;
            }
            if (! str_starts_with($t, 'R$')) {
                $levelText[] = $t;
            }
        }

        preg_match(self::MONEY_END, $this->lines[$a], $money);
        $valor = MoneyParser::toCentavos($money[1] ?? '');

        return new RawCargo(
            nome: $nome,
            vagas: $vagas,
            cadastroReserva: $cr,
            escolaridade: EscolaridadeParser::parse(implode(' ', $levelText)) ?? $sectionLevel,
            salario: $valor === null ? null : new SalaryInfo(base: $valor, text: 'R$ ' . ($money[1] ?? '')),
            jornada: $jornada,
        );
    }

    private static function isNameCell(string $text): bool
    {
        $t = trim($text);

        return $t !== ''
            && preg_match('/\p{L}/u', $t) === 1
            && ! str_ends_with($t, ':')
            && ! preg_match(self::KNOWN_CELL, $t)
            && ! preg_match(self::VAGAS, $t);
    }

    private static function cleanName(string $name): string
    {
        // Referência legal que vazou do rodapé ("Psicólogo * LEI Nº 9.735, DE 28 DE…").
        $name = (string) preg_replace('/\s*\*?\s*\b(?:LEI|DECRETO|RESOLU[CÇ][AÃ]O)\s+(?:COMPLEMENTAR\s+)?N[º°o.].*$/iu', '', $name);
        $name = (string) preg_replace(self::FOOTNOTE_MARK, '', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);
        // "Telefonista- Recepcionista" (quebra de linha no hífen)
        $name = (string) preg_replace('/(\p{L})- (\p{Lu})/u', '$1-$2', $name);

        return trim($name, " \t-–*");
    }

    /**
     * Células de uma linha: trechos separados por 2+ espaços, com a coluna (em caracteres).
     *
     * @return list<array{text: string, col: int}>
     */
    private static function segments(string $line): array
    {
        preg_match_all('/\S+(?: \S+)*/u', $line, $m, PREG_OFFSET_CAPTURE);
        $out = [];
        foreach ($m[0] as [$text, $offset]) {
            $out[] = ['text' => $text, 'col' => mb_strlen(substr($line, 0, $offset))];
        }

        return $out;
    }

    // ------------------------------------------------------ cronograma/taxa

    /** @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null} */
    private function inscricoes(CarbonImmutable $ref): array
    {
        foreach ($this->lines as $i => $line) {
            $n = TextNormalizer::normalize($line);
            if (! preg_match('/^(?:periodo (?:de|das|para) inscric|inscricoes? (?:pela|via|atraves|on-?line|no site|:)|recebimento (?:das|de) inscric|prazo (?:de|das|para) inscric)/', $n)
                && ! preg_match('/^inscricoes\b/', $n)) {
                continue;
            }
            if (preg_match('/resultado|homolog|recurso|isenc|deferid|indeferid/', $n)) {
                continue;
            }
            [$inicio, $fim] = PtDateParser::parseRange($this->dateFragments($i - 1, $i + 3), $ref);
            if ($fim === null) {
                [$inicio, $fim] = PtDateParser::parseRange(implode(' ', array_slice($this->lines, $i, 3)), $ref);
            }
            if ($fim !== null) {
                return [$inicio, $fim];
            }
        }

        return $this->inscricoesCronograma($ref);
    }

    /**
     * Cronograma com a data antes do evento (modelo da Objetiva):
     * "30/10/2026   Abertura do período para solicitação de inscrição – Às 13h". Vale o último
     * período aberto (reabertura/"novo período") e o encerramento que vem depois dele.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function inscricoesCronograma(CarbonImmutable $ref): array
    {
        $inicio = null;
        $fim = null;
        foreach ($this->lines as $line) {
            if (! preg_match('/^\s*(\d{1,2}\/\d{1,2}\/\d{4})\b(.*)$/u', $line, $m)) {
                continue;
            }
            $event = TextNormalizer::normalize($m[2]);
            if (! str_contains($event, 'inscric') || preg_match('/isenc|reserv|cota|atendimento|homolog|condic|jurad/', $event)) {
                continue;
            }
            $event = (string) preg_replace('/^[\W\d]+/u', '', $event);   // nota "(7)" logo após a data
            if (preg_match('/^(?:abertura|inicio) d[oa] (?:novo )?periodo/', $event)) {
                $inicio = PtDateParser::parse($m[1], $ref);
                $fim = null;
            } elseif ($inicio !== null && preg_match('/^(?:encerramento|termino|fim) d[oa] (?:novo )?periodo/', $event)) {
                $fim = PtDateParser::parse($m[1], $ref);
            }
        }

        return $fim === null ? [null, null] : [$inicio, $fim];
    }

    private function prova(CarbonImmutable $ref): ?CarbonImmutable
    {
        foreach ($this->lines as $i => $line) {
            $n = TextNormalizer::normalize($line);
            if (! preg_match('/provas? objetivas?|prova escrita/', $n) || ! preg_match('/data|aplicacao|realizacao|serao? realizad|serao? aplicad/', $n)) {
                continue;
            }
            if (preg_match('/gabarito|resultado|recurso|local|nota|consulta|lacre|convoca|divulga/', $n)) {
                continue;
            }
            $frags = $this->dateFragments($i, $i + 2);
            if (preg_match('/\d{1,2}\/\d{1,2}\/\d{4}/', $frags, $d)) {
                return PtDateParser::parse($d[0], $ref);
            }
            $inline = PtDateParser::parse(implode(' ', array_slice($this->lines, $i, 2)), $ref);
            if ($inline !== null && preg_match('/\d{4}/', $line)) {
                return $inline;
            }
        }

        return null;
    }

    /** Só os trechos de data da coluna da direita do cronograma ("18/09 a", "15/10/2026"). */
    private function dateFragments(int $from, int $to): string
    {
        $parts = [];
        for ($j = max(0, $from); $j <= $to && isset($this->lines[$j]); $j++) {
            foreach (self::segments($this->lines[$j]) as $s) {
                if (preg_match('/^\d{1,2}(?:\/\d{1,2}(?:\/\d{2,4})?)?(?:\s*(?:a|e|e\/ou|até)\s*(?:\d{1,2}(?:\/\d{1,2}(?:\/\d{2,4})?)?)?)?$/u', trim($s['text']))) {
                    $parts[] = trim($s['text']);
                }
            }
        }

        return implode(' ', $parts);
    }

    /** @return array{0: int|null, 1: int|null} */
    private function taxa(): array
    {
        $values = [];
        foreach ($this->lines as $i => $line) {
            $n = TextNormalizer::normalize($line);
            if (! preg_match('/(valor|valores) d[ae]s? taxas? de inscric|taxas? de inscric[a-z]*\s*:/', $n)) {
                continue;
            }
            foreach (array_slice($this->lines, $i, 8) as $l) {
                if (preg_match_all('/R\$\s*(\d{1,3}(?:\.\d{3})*,\d{2})/u', $l, $m)) {
                    foreach ($m[1] as $v) {
                        $c = MoneyParser::toCentavos($v);
                        if ($c !== null && $c > 0 && $c <= 100000) {
                            $values[] = $c;
                        }
                    }
                }
            }
            if ($values !== []) {
                break;
            }
        }

        return $values === [] ? [null, null] : [min($values), max($values)];
    }

    private function numeroEdital(): ?string
    {
        $head = implode(' ', array_slice($this->lines, 0, 80));
        foreach (['/concurso\s+p[úu]blico\s+n[º°o.]*\s*(\d{1,4})\s*\/\s*(\d{4})/iu', '/edital\s+(?:de\s+abertura\s+)?n[º°o.]*\s*(\d{1,4})\s*\/\s*(\d{4})/iu'] as $re) {
            if (preg_match($re, $head, $m)) {
                return sprintf('%02d/%s', (int) $m[1], $m[2]);
            }
        }

        return null;
    }
}
