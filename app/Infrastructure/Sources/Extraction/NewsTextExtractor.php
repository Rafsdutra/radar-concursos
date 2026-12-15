<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Extraction;

use App\Application\Collection\DTO\RawCargo;
use App\Domain\Concursos\Cargos\NotACargo;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;
use App\Domain\Normalization\EscolaridadeParser;
use App\Domain\Normalization\MoneyParser;
use App\Domain\Normalization\PtDateParser;
use App\Domain\Normalization\SalaryInfo;
use App\Domain\Normalization\TextNormalizer;
use Carbon\CarbonImmutable;

/**
 * Extração heurística de dados estruturados do texto de notícias de concursos
 * (agregadores). Recebe os blocos do corpo da matéria, em ordem.
 *
 * É deliberadamente conservador: prefere deixar um campo vazio (e o concurso ir para
 * a fila de revisão) a inventar um valor.
 */
final class NewsTextExtractor
{
    private const array NAME_CONNECTORS = ['de', 'da', 'do', 'das', 'dos', 'em', 'a', 'o', 'à', 'às', 'ao', 'aos', 'para'];

    private const string CARGO_CONTEXT = '/vaga|cargo|fun[cç][aã]o|fun[cç][oõ]es|cadastro|oportunidade|especialidade|profissionais|contrata/iu';

    /**
     * Parágrafo ou título sobre o conteúdo da prova ("Saiba quais disciplinas foram exigidas de acordo com o
     * cargo:", "Conhecimentos específicos para o Cargo 1: Analista Técnico"): a lista seguinte é de
     * disciplinas, mesmo que o texto cite o cargo. Testado no texto normalizado (sem acento).
     */
    private const string PROVA_CONTEXT = '/\b(?:disciplinas?|conteudo programatico|materias|questoes|conhecimentos (?:gerais|especificos|basicos|tecnicos))\b/';

    /** @param  list<array{type: string, text: string}>  $blocks  type: p | li | h */
    public function extract(array $blocks, ?CarbonImmutable $ref = null): ExtractedNews
    {
        $ref ??= CarbonImmutable::today();
        $blocks = array_values(array_filter(
            array_map(fn(array $b) => ['type' => $b['type'], 'text' => $this->clean($b['text'])], $blocks),
            fn(array $b) => $b['text'] !== '',
        ));

        $text = implode("\n", array_column($blocks, 'text'));
        $sentences = $this->sentences($blocks);

        [$inicio, $fim] = $this->inscricoes($sentences, $ref);
        [$taxaMin, $taxaMax] = $this->taxa($sentences);

        return new ExtractedNews(
            cargos: $this->cargos($blocks),
            salarioFaixa: $this->salario($sentences),
            inscricaoInicio: $inicio,
            inscricaoFim: $fim,
            dataProva: $this->prova($sentences, $ref),
            taxaMin: $taxaMin,
            taxaMax: $taxaMax,
            numeroEdital: $this->numeroEdital($text),
            escolaridades: $this->escolaridadesCitadas($text),
            text: $text,
        );
    }

    // ---------------------------------------------------------------- cargos

    /**
     * @param  list<array{type: string, text: string}>  $blocks
     * @return list<RawCargo>
     */
    private function cargos(array $blocks): array
    {
        /** @var array<string, RawCargo> $cargos */
        $cargos = [];
        $listContext = false;
        $contextEscolaridade = null;

        $contextFormacao = null;

        foreach ($blocks as $block) {
            if ($block['type'] === 'h') {
                $listContext = (bool) preg_match(self::CARGO_CONTEXT, $block['text']) && ! self::isProvaContext($block['text']);
                $contextEscolaridade = null;
                $contextFormacao = null;

                continue;
            }

            if ($block['type'] === 'li') {
                if ($listContext && ($cargo = $this->cargoFromListItem($block['text'], $contextEscolaridade)) !== null) {
                    $this->merge($cargos, $this->comFormacao($cargo, $contextFormacao ?? $this->formacaoDoTexto($block['text'])));
                }

                continue;
            }

            // parágrafo
            if (self::isProvaContext($block['text'])) {
                $listContext = false;

                continue;
            }
            // Rótulo de grupo entre as listas ("Secretaria de Estado da Educação (SEDUC)", "Nível
            // superior"): concursos unificados agrupam os cargos por órgão. Não encerra a seção.
            if ($listContext && self::isGroupLabel($block['text'])) {
                $contextEscolaridade = $this->escolaridadeDoContexto($block['text']) ?? $contextEscolaridade;

                continue;
            }

            $listContext = (bool) preg_match(self::CARGO_CONTEXT, $block['text']);
            $contextEscolaridade = $this->escolaridadeDoContexto($block['text']);
            $contextFormacao = $this->formacaoDoTexto($block['text']);

            if (! $listContext) {
                continue;
            }

            foreach ($this->cargosFromProse($block['text'], $contextEscolaridade) as $cargo) {
                $this->merge($cargos, $this->comFormacao($cargo, $contextFormacao));
            }
        }

        return array_values($cargos);
    }

    /** Lista de disciplinas da prova. Disciplina de professor ("vagas nas seguintes disciplinas") é área do cargo. */
    private static function isProvaContext(string $text): bool
    {
        $n = TextNormalizer::normalize($text);

        return preg_match(self::PROVA_CONTEXT, $n) === 1 && preg_match('/\b(?:professor(?:es|a)?|docentes?|magisterio)\b/', $n) !== 1;
    }

    /** Parágrafo curto que nomeia um grupo, não uma frase: sem pontuação final nem valores. */
    private static function isGroupLabel(string $text): bool
    {
        $text = trim($text);

        return $text !== '' && mb_strlen($text) <= 100
            && ! preg_match('/[.!?;]$/u', $text)
            && ! str_contains($text, 'R$')
            && ! self::isListIntro($text);
    }

    /**
     * Frase que apresenta a lista seguinte ("O edital prevê a análise de requisitos como:", "A avaliação
     * será composta por:"): não é rótulo de grupo, ela mesma diz se a lista é de cargos. Sem isso, a lista
     * de uma etapa (requisitos da avaliação psicológica, exames de saúde) logo depois de um parágrafo que
     * cita "o cargo" virava cargos.
     */
    private static function isListIntro(string $text): bool
    {
        return str_ends_with($text, ':')
            && preg_match('/^(o|a|os|as|um|uma|sao|serao|entre)\s/', TextNormalizer::normalize($text)) === 1
            && str_word_count(TextNormalizer::normalize($text)) >= 4;
    }

    /** "graduação em qualquer área", "qualquer curso superior", "nível superior em qualquer formação" */
    private function formacaoDoTexto(string $text): ?Formacao
    {
        return preg_match('/qualquer (area|curso|formacao|graduacao)|em qualquer area de formacao|diploma de qualquer curso/', TextNormalizer::normalize($text))
            ? Formacao::QualquerArea
            : null;
    }

    private function comFormacao(RawCargo $cargo, ?Formacao $formacao): RawCargo
    {
        return $formacao === null ? $cargo : $cargo->with(formacao: $formacao);
    }

    private function cargoFromListItem(string $text, ?Escolaridade $context): ?RawCargo
    {
        if (! preg_match('/^(?<nome>[^(:]+?)\s*(?:\((?<det>[^)]*)\))?\s*(?:(?:\s[–-]\s|:)\s*(?<resto>.*))?$/u', $text, $m)) {
            return null;
        }

        $nome = $this->cleanName($m['nome']);
        if ($nome === null) {
            return null;
        }

        $det = $m['det'] ?? '';
        $resto = $m['resto'] ?? '';
        $vagas = $this->sumVagas($det);
        if ($vagas === null && preg_match('/^\s*(\d[\d.]*)\s*$/', $det, $d)) {
            $vagas = (int) str_replace('.', '', $d[1]);
        }
        $cr = (bool) preg_match('/\bcr\b|cadastro/iu', $det . ' ' . $resto);
        $salario = str_contains($det . $resto, 'R$') ? MoneyParser::parse($det . ' ' . $resto) : null;
        $escolaridade = EscolaridadeParser::parse($resto) ?? $context;

        return new RawCargo(nome: $nome, vagas: $vagas, cadastroReserva: $cr, escolaridade: $escolaridade, salario: $salario);
    }

    /** @return list<RawCargo> */
    private function cargosFromProse(string $text, ?Escolaridade $context): array
    {
        $out = [];

        // "Professor (70), Professor de Educação Infantil (40) e Técnico em Meio Ambiente (1)"
        if (preg_match_all('/([\p{Lu}][\p{L}\p{M}\s\/]{1,90}?)\s*\((\d[\d.]*)\)/u', $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $nome = $this->cleanName($this->nameSuffix($m[1]));
                if ($nome !== null) {
                    $out[] = new RawCargo(nome: $nome, vagas: (int) str_replace('.', '', $m[2]), escolaridade: $context);
                }
            }
        }

        // "cadastro reserva para Contador, Enfermeiro, Farmacêutico e Psicólogo."
        if (preg_match('/cadastro\s+(?:de\s+)?reserva\s+(?:para|nos cargos de|de)\s+(.+?)(?:\.\s|\.$|;|$)/iu', $text, $m)) {
            foreach (preg_split('/,\s*|\s+e\s+/u', $m[1]) ?: [] as $piece) {
                $nome = $this->cleanName($this->nameSuffix(trim((string) preg_replace('/\(.*?\)/u', '', $piece))));
                if ($nome !== null) {
                    $out[] = new RawCargo(nome: $nome, cadastroReserva: true, escolaridade: $context);
                }
            }
        }

        return $out;
    }

    /** Soma "202 vagas + CR, 13 vagas + CR PcD, 35 vagas" → 250. */
    private function sumVagas(string $det): ?int
    {
        if (! preg_match_all('/(\d[\d.]*)\s*vagas?/iu', $det, $m)) {
            return null;
        }

        return array_sum(array_map(static fn(string $n) => (int) str_replace('.', '', $n), $m[1]));
    }

    /**
     * Fica com a sequência final de palavras que formam um nome de cargo:
     * "Também haverá vagas para Médico" → "Médico".
     */
    private function nameSuffix(string $candidate): string
    {
        $tokens = preg_split('/\s+/u', trim($candidate)) ?: [];
        $kept = [];
        for ($i = count($tokens) - 1; $i >= 0; $i--) {
            $tok = $tokens[$i];
            $isCapitalized = (bool) preg_match('/^[\p{Lu}\d]/u', $tok) || preg_match('/^[IVX]+$/', $tok);
            if ($isCapitalized || in_array(mb_strtolower($tok), self::NAME_CONNECTORS, true) || str_contains($tok, '/')) {
                array_unshift($kept, $tok);

                continue;
            }
            break;
        }
        while ($kept !== [] && in_array(mb_strtolower($kept[0]), self::NAME_CONNECTORS, true)) {
            array_shift($kept);
        }

        return implode(' ', $kept);
    }

    private function cleanName(string $nome): ?string
    {
        // Listas com ";" ("Informática; e Matemática"): fica com o primeiro item; tira conectivo solto no fim.
        $nome = explode(';', $nome)[0];
        $nome = (string) preg_replace('/\s+(e|ou)$/u', '', trim($nome));
        $nome = trim((string) preg_replace('/\s+/u', ' ', $nome), " \t\n\r\0\x0B.,;:-–");
        if ($nome === '' || mb_strlen($nome) < 3 || mb_strlen($nome) > 90) {
            return null;
        }
        if (! preg_match('/^[\p{Lu}]/u', $nome) || str_word_count(TextNormalizer::normalize($nome)) > 10) {
            return null;
        }

        return self::isNoiseName($nome) ? null : $nome;
    }

    /** Trechos que aparecem como "cargo" nas listas, mas não são (cotas, grupos, órgãos, editais...). */
    public static function isNoiseName(string $nome): bool
    {
        if (NotACargo::matches($nome)) {
            return true;
        }
        $n = TextNormalizer::normalize($nome);

        return (bool) preg_match('/^(pcd|ppi|ac|cr|pr|sc|rs|ma|edital|anexo|lei|cadunico|enem|r)$/', $n)
            || (bool) preg_match('/^(prefeitura|camara|municipio|secretaria|governo|estado|instituto|fundacao|universidade|banca)\b/', $n)
            || (bool) preg_match('/^(grupo [ivxlc\d]+|pessoas\b|ampla concorrencia|edital\b|vagas?\b|cotas?\b|reserva\b|candidatos?\b|negros?\b|indigenas?\b|quilombolas?\b|deficien)/', $n);
    }

    /** @param  array<string, RawCargo>  $cargos */
    private function merge(array &$cargos, RawCargo $cargo): void
    {
        $key = TextNormalizer::normalize($cargo->nome);
        $existing = $cargos[$key] ?? null;
        if ($existing === null) {
            $cargos[$key] = $cargo;

            return;
        }

        $cargos[$key] = $existing->with(
            vagas: $existing->vagas ?? $cargo->vagas,
            cadastroReserva: $existing->cadastroReserva || $cargo->cadastroReserva,
            escolaridade: $existing->escolaridade ?? $cargo->escolaridade,
            salario: $existing->salario ?? $cargo->salario,
        );
    }

    /** Se o parágrafo fala de um único nível ("No nível superior, ..."), os cargos dele herdam esse nível. */
    private function escolaridadeDoContexto(string $text): ?Escolaridade
    {
        $t = TextNormalizer::normalize($text);
        if (! preg_match_all('/(?:nivel|niveis|ensino|formacao|escolaridade)\s+(?:de\s+)?(fundamental|medio|tecnico|superior)(?:\s+(?:ou|e)\s+(fundamental|medio|tecnico|superior))?/', $t, $m, PREG_SET_ORDER)) {
            return null;
        }

        $levels = [];
        foreach ($m as $match) {
            foreach ([1, 2] as $i) {
                if (! empty($match[$i])) {
                    $level = Escolaridade::from($match[$i] === 'tecnico' ? 'medio' : $match[$i]);
                    $levels[$level->value] = $level;
                }
            }
        }

        return count($levels) === 1 ? array_values($levels)[0] : null;
    }

    // ---------------------------------------------------------------- demais campos

    /** @param  list<string>  $sentences */
    private function salario(array $sentences): ?SalaryInfo
    {
        foreach ($sentences as $s) {
            if (str_contains($s, 'R$') && preg_match('/remunera|sal[aá]ri|vencimento|ganho|subs[ií]dio|bolsa|pag(a|am|ar)/iu', $s)
                && ! preg_match('/taxa/iu', $s)) {
                $info = MoneyParser::parse($s);
                if (! $info->isUnknown()) {
                    return $info;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $sentences
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function inscricoes(array $sentences, CarbonImmutable $ref): array
    {
        $preferred = null;
        $first = null;

        foreach ($sentences as $s) {
            if (! preg_match('/inscri/iu', $s) || preg_match('/isen[cç]/iu', $s)) {
                continue;
            }
            $ranges = PtDateParser::parseAllRanges($s, $ref);
            if ($ranges === []) {
                // "inscrições até 24 de novembro de 2026"
                if (preg_match('/(?:at[eé]|encerra\w*(?:\s+(?:em|no dia))?|prazo final[^0-9]*)\s+(?:o dia\s+)?(\d{1,2}[^.;]*)/iu', $s, $m)
                    && ($date = PtDateParser::parse($m[1], $ref)) !== null) {
                    $ranges = [[null, $date]];
                } else {
                    continue;
                }
            }

            $first ??= $ranges[0];
            if (preg_match('/reab|prorrog|novo prazo|retific|reaberto|estendid|ampliad/iu', $s)) {
                $preferred = $ranges[count($ranges) - 1];
            }
        }

        return $preferred ?? $first ?? [null, null];
    }

    /** @param  list<string>  $sentences */
    private function prova(array $sentences, CarbonImmutable $ref): ?CarbonImmutable
    {
        foreach ($sentences as $s) {
            if (preg_match('/\bprova/iu', $s)
                && preg_match('/previst|programad|marcad|agendad|aplicad|realizad|acontece|ocorre|ser[aá]\b|dia\s+\d/iu', $s)
                && ! preg_match('/inscri[çc]/iu', $s)
                && ($date = PtDateParser::parse($s, $ref)) !== null) {
                return $date;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $sentences
     * @return array{0: int|null, 1: int|null}
     */
    private function taxa(array $sentences): array
    {
        foreach ($sentences as $s) {
            if (preg_match('/taxa/iu', $s) && str_contains($s, 'R$')) {
                $amounts = MoneyParser::amounts($s);
                if ($amounts !== []) {
                    return [min($amounts), max($amounts)];
                }
            }
        }

        return [null, null];
    }

    private function numeroEdital(string $text): ?string
    {
        if (preg_match('/edital\s+(?:de\s+abertura\s+)?(?:n[º°o.]*\s*)(\d{1,4}\s*\/\s*\d{4})/iu', $text, $m)) {
            return (string) preg_replace('/\s+/', '', $m[1]);
        }

        return null;
    }

    /** @return list<Escolaridade> */
    private function escolaridadesCitadas(string $text): array
    {
        $t = TextNormalizer::normalize($text);
        $found = [];
        foreach (['fundamental', 'medio', 'tecnico', 'superior'] as $level) {
            if (preg_match('/(?:nivel|niveis|ensino|formacao)\s+(?:[a-z]+\s+){0,3}?' . $level . '|' . '(?:fundamental|medio|tecnico|superior)\s*(?:,|e|ou)\s*' . $level . '/', $t)) {
                $found[] = Escolaridade::from($level);
            }
        }

        return $found;
    }

    // ---------------------------------------------------------------- utilitários

    private function clean(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @param  list<array{type: string, text: string}>  $blocks
     * @return list<string>
     */
    private function sentences(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            // Divide em frases sem quebrar valores ("R$ 1.000,00") nem abreviações ("nº.")
            foreach (preg_split('/(?<=[.!?])\s+(?=[\p{Lu}])/u', $b['text']) ?: [] as $s) {
                $s = trim($s);
                if ($s !== '') {
                    $out[] = $s;
                }
            }
        }

        return $out;
    }
}
