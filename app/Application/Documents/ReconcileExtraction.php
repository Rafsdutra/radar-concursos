<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Domain\Concursos\Cargos\CargoName;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Concursos\Fingerprint;
use App\Domain\Enums\DataAuthority;
use App\Domain\Normalization\SalaryInfo;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Cargo;
use App\Models\Concurso;

/**
 * Compara a extração do LLM com o concurso, campo a campo:
 * - vazio, ou vindo só da fonte (agregador) → o LLM preenche (o edital vale mais que a notícia);
 * - definido pela leitura do edital e igual → concordância;
 * - definido pela leitura do edital e diferente → conflito (vai para a revisão humana);
 * - definido na revisão manual → nunca é tocado.
 * Cargos: casam pelo nome, ou pelo nome contido sem ambiguidade (adotando o nome do LLM quando é mais
 * completo). Cargo que só o LLM achou entra se as regras não leram nenhum, se leram bem menos (≤ 1/4:
 * leitura falhou, e os cargos delas que não casaram saem) ou se o nome dele aparece no texto do edital
 * (CargoName::foundIn); senão é conflito. Cargo das regras que é só pedaço de um cargo do LLM que fica
 * na lista, ou mistura de dois deles ("de Votorantim"; "Agente Comunitário de Saúde" diante das
 * lotações), sai; nome das regras com sobra da linha vizinha adota o do LLM (CargoName::contaminated).
 */
final class ReconcileExtraction
{
    /** @var list<array{campo: string, cargo: string|null, atual: string|null, sugerido: string|null}> */
    private array $conflicts = [];

    private int $filled = 0;

    private int $agreed = 0;

    /** Texto do edital normalizado, para conferir cargos que só o LLM leu ('' = sem texto). */
    private string $text = '';

    /**
     * @param  array<string, mixed>  $payload  formato de EditalSchema
     * @param  string|null  $text  texto do edital (null ou vazio: PDF escaneado, sem como conferir)
     */
    public function __invoke(Concurso $concurso, array $payload, string $url, ?string $text = null): Reconciliation
    {
        $concurso->loadMissing(['orgao', 'municipio', 'cargos']);
        $this->conflicts = [];
        $this->filled = 0;
        $this->agreed = 0;
        $this->text = TextNormalizer::normalize($text);

        $raw = LlmPayload::toRaw($concurso, $payload, $url);
        /** @var array<string, int> $stamps */
        $stamps = (array) ($concurso->field_authority ?? []);

        $fill = [
            'numeroEdital' => $this->decide(
                $stamps,
                'numero_edital',
                'Número do edital',
                null,
                Fingerprint::normalizeEdital($concurso->numero_edital),
                Fingerprint::normalizeEdital($raw->numeroEdital),
            ) ? $raw->numeroEdital : null,
            'inscricaoInicio' => $this->decide($stamps, 'inscricao_inicio', 'Início das inscrições', null, $concurso->inscricao_inicio?->toDateString(), $raw->inscricaoInicio?->toDateString())
                ? $raw->inscricaoInicio : null,
            'inscricaoFim' => $this->decide($stamps, 'inscricao_fim', 'Fim das inscrições', null, $concurso->inscricao_fim?->toDateString(), $raw->inscricaoFim?->toDateString())
                ? $raw->inscricaoFim : null,
            'dataProva' => $this->decide($stamps, 'data_prova', 'Data da prova', null, $concurso->data_prova?->toDateString(), $raw->dataProva?->toDateString())
                ? $raw->dataProva : null,
            'taxaMin' => $this->decide($stamps, 'taxa_min_centavos', 'Taxa mínima', null, self::money($concurso->taxa_min_centavos), self::money($raw->taxaMin))
                ? $raw->taxaMin : null,
            'taxaMax' => $this->decide($stamps, 'taxa_max_centavos', 'Taxa máxima', null, self::money($concurso->taxa_max_centavos), self::money($raw->taxaMax))
                ? $raw->taxaMax : null,
        ];

        // Cópias: a comparação ajusta o nome em memória (renomeação) sem tocar no modelo carregado.
        $concurso->setRelation('cargos', $concurso->cargos->map(static fn(Cargo $c) => clone $c));
        [$cargos, $renames, $removals] = $this->cargos($concurso, $raw->cargos);
        $hasFill = $cargos !== [] || $renames !== [] || $removals !== []
            || array_filter($fill, static fn($v) => $v !== null) !== [];

        $fills = ! $hasFill ? null : new RawConcurso(
            url: $url,
            titulo: $concurso->titulo,
            orgaoNome: $concurso->orgao->nome,
            uf: $concurso->uf,
            municipioNome: $concurso->municipio?->nome,
            esfera: $concurso->esfera,
            numeroEdital: $fill['numeroEdital'],
            inscricaoInicio: $fill['inscricaoInicio'],
            inscricaoFim: $fill['inscricaoFim'],
            dataProva: $fill['dataProva'],
            taxaMin: $fill['taxaMin'],
            taxaMax: $fill['taxaMax'],
            cargos: $cargos,
            confianca: LlmPayload::CONFIANCA,
        );

        return new Reconciliation($fills, $this->conflicts, $this->filled, $this->agreed, $renames, $removals);
    }

    /**
     * Casa os cargos do LLM com os lidos pelas regras: nome igual; senão nome "contido" sem ambiguidade
     * (as palavras de um estão todas no outro, ex.: "Desenvolvimento Sistemas" ↔ "Técnico em
     * Desenvolvimento de Sistemas"), e aí o cargo adota o nome do LLM.
     *
     * @param  list<RawCargo>  $suggested
     * @return array{0: list<RawCargo>, 1: array<int, string>, 2: list<int>} cargos (parciais) a aplicar,
     *     renomeações (id => nome) e cargos a remover
     */
    private function cargos(Concurso $concurso, array $suggested): array
    {
        $renames = [];
        $removals = [];
        $placeholder = GenericCargo::KEY;
        /** @var array<string, Cargo> $known */
        $known = [];
        foreach ($concurso->cargos as $cargo) {
            if ($cargo->nome_normalizado !== $placeholder) {
                $known[$cargo->nome_normalizado] = $cargo;
            }
        }

        /** @var array<string, RawCargo> $llm */
        $llm = [];
        foreach ($suggested as $rc) {
            $key = TextNormalizer::normalize($rc->nome);
            if ($key !== '' && ! isset($llm[$key])) {
                $llm[$key] = $rc;
            }
        }

        $matches = $this->match($known, $llm);
        $unmatchedLlm = array_diff_key($llm, $matches);
        $matchedKnown = array_flip(array_values($matches));
        // Regras com bem menos cargos que o LLM (ex.: leram um cabeçalho como cargo): o quadro do LLM prevalece.
        $rulesFailed = count($llm) >= 4 && count($known) * 4 <= count($llm);

        $out = [];
        foreach ($matches as $llmKey => $knownKey) {
            $cargo = $known[$knownKey];
            $rc = $llm[$llmKey];
            // Adota o nome do LLM quando ele é mais completo (o das regras saiu truncado) ou quando o
            // das regras traz lixo do PDF (marca de nota, referência legal).
            // ("Contador*²" e "Contador" já têm a mesma chave normalizada, mas o nome exibido muda.)
            $better = ($llmKey !== $knownKey && mb_strlen((string) $llmKey) > mb_strlen((string) $knownKey))
                || (self::garbled($cargo->nome) && ! self::garbled($rc->nome))
                || CargoName::contaminated((string) $knownKey, (string) $llmKey, array_map('strval', array_keys($llm)));
            if ($cargo->nome !== $rc->nome && $better && ! self::reviewed($cargo)) {
                $renames[$cargo->id] = $rc->nome;
                $cargo->nome = $rc->nome; // os campos parciais abaixo usam o nome novo
            }
            $partial = $this->cargoFields($cargo, $rc);
            if ($partial !== null) {
                $out[] = $partial;
            }
        }

        $added = [];
        foreach ($unmatchedLlm as $llmKey => $rc) {
            if ($known === [] || $rulesFailed || CargoName::foundIn((string) $llmKey, $this->text)) {
                $out[] = $rc; // o quadro (ou o que faltava dele) vem do LLM
                $added[] = (string) $llmKey;
                $this->filled++;
            } else {
                $this->conflict('Cargo não lido pelas regras', $rc->nome, null, 'incluir');
            }
        }

        // Cargos do LLM que ficam na lista (casados ou acrescentados): um cargo das regras que é só
        // pedaço de um deles, ou a mistura de dois (linhas vizinhas coladas), sai.
        $kept = array_map('strval', [...array_keys($matches), ...$added]);
        foreach ($known as $key => $cargo) {
            if (isset($matchedKnown[$key]) || self::reviewed($cargo)) {
                continue;
            }
            if ($rulesFailed || CargoName::coveredBy((string) $key, $kept)) {
                $removals[] = $cargo->id;
            }
        }

        return [$out, $renames, $removals];
    }

    /**
     * @param  array<string, Cargo>  $known
     * @param  array<string, RawCargo>  $llm
     * @return array<string, string> chave do LLM => chave do cargo lido pelas regras
     */
    private function match(array $known, array $llm): array
    {
        $matches = [];
        foreach ($llm as $key => $rc) {
            if (isset($known[$key])) {
                $matches[$key] = $key;
            }
        }

        // Nome contido: só quando o par é único nos dois sentidos.
        $candidates = [];
        foreach (array_diff_key($llm, $matches) as $lk => $rc) {
            foreach (array_diff_key($known, array_flip($matches)) as $kk => $cargo) {
                if (CargoName::contained((string) $lk, (string) $kk)) {
                    $candidates[$lk][] = $kk;
                }
            }
        }
        $byKnown = [];
        foreach ($candidates as $lk => $kks) {
            foreach ($kks as $kk) {
                $byKnown[$kk][] = $lk;
            }
        }
        foreach ($candidates as $lk => $kks) {
            if (count($kks) === 1 && count($byKnown[$kks[0]]) === 1) {
                $matches[(string) $lk] = $kks[0];
            }
        }

        return $matches;
    }

    /** "Contador*²", "Psicólogo * LEI Nº 9.735…": nome lido com sobras do rodapé. */
    private static function garbled(string $nome): bool
    {
        return preg_match('/\*|[¹²³⁴⁵⁶⁷⁸⁹⁰]|\b(?:LEI|DECRETO)\s+N[º°o.]/iu', $nome) === 1;
    }

    /** Cargo com algum campo definido na revisão manual: não é renomeado nem removido. */
    private static function reviewed(Cargo $cargo): bool
    {
        return in_array(DataAuthority::Manual->value, (array) ($cargo->field_authority ?? []), true);
    }

    private function cargoFields(Cargo $cargo, RawCargo $rc): ?RawCargo
    {
        /** @var array<string, int> $stamps */
        $stamps = (array) ($cargo->field_authority ?? []);
        $nome = $cargo->nome;

        $vagas = $this->decide($stamps, 'vagas', 'Vagas', $nome, self::int($cargo->vagas), self::int($rc->vagas));
        $escolaridade = $this->decide($stamps, 'escolaridade', 'Escolaridade', $nome, $cargo->escolaridade?->value, $rc->escolaridade?->value);
        $formacao = $this->decide($stamps, 'formacao', 'Formação', $nome, $cargo->formacao_declarada?->value, $rc->formacao?->value);
        $jornada = $this->decide($stamps, 'jornada', 'Jornada', $nome, self::hours($cargo->jornada), self::hours($rc->jornada), $cargo->jornada, $rc->jornada);

        // Compara base com base e total com total: as regras costumam ler só o vencimento, e a IA
        // também a remuneração com gratificação — R$ 4.923,15 × R$ 7.573,13 não é divergência.
        $own = ! $cargo->salario_estimado && ! $cargo->salario_desconhecido;
        [$ownBase, $ownTotal] = $own ? [$cargo->salario_base, $cargo->remuneracao_total] : [null, null];
        [$sugBase, $sugTotal] = [$rc->salario?->base, $rc->salario?->total];
        [$current, $suggested] = match (true) {
            $ownBase !== null && $sugBase !== null => [$ownBase, $sugBase],
            $ownTotal !== null && $sugTotal !== null => [$ownTotal, $sugTotal],
            default => [$ownTotal ?? $ownBase, $sugTotal ?? $sugBase],
        };
        $salario = $this->decide($stamps, 'salario', 'Salário', $nome, self::money($current), self::money($suggested));
        // Mesmo vencimento, e só a IA trouxe o total: a lacuna é preenchida.
        if (! $salario && $current !== null && $current === $suggested && $ownTotal === null && $sugTotal !== null
            && ($stamps['salario'] ?? 0) < DataAuthority::Manual->value) {
            $salario = true;
            $this->filled++;
        }

        if (! $vagas && ! $escolaridade && ! $formacao && ! $jornada && ! $salario) {
            return null;
        }

        return new RawCargo(
            nome: $cargo->nome,
            vagas: $vagas ? $rc->vagas : null,
            cadastroReserva: $rc->cadastroReserva,
            escolaridade: $escolaridade ? $rc->escolaridade : null,
            salario: $salario && $rc->salario instanceof SalaryInfo ? $rc->salario : null,
            jornada: $jornada ? $rc->jornada : null,
            formacao: $formacao ? $rc->formacao : null,
        );
    }

    /**
     * Decide um campo. Compara as formas normalizadas ($current/$suggested); $currentLabel/$suggestedLabel
     * são o que aparece na revisão quando diferem.
     *
     * @param  array<string, int>  $stamps
     * @return bool true = o valor sugerido deve ser aplicado
     */
    private function decide(
        array $stamps,
        string $field,
        string $label,
        ?string $cargo,
        ?string $current,
        ?string $suggested,
        ?string $currentLabel = null,
        ?string $suggestedLabel = null,
    ): bool {
        if ($suggested === null) {
            return false;
        }
        $authority = $stamps[$field] ?? DataAuthority::Fonte->value;
        if ($authority >= DataAuthority::Manual->value) {
            return false; // revisão manual prevalece sempre
        }
        if ($current === null || $authority < DataAuthority::Edital->value) {
            $this->filled++;

            return true;
        }
        if ($current === $suggested) {
            $this->agreed++;

            return false;
        }
        $this->conflict($label, $cargo, $currentLabel ?? $current, $suggestedLabel ?? $suggested);

        return false;
    }

    private function conflict(string $campo, ?string $cargo, ?string $atual, ?string $sugerido): void
    {
        $this->conflicts[] = ['campo' => $campo, 'cargo' => $cargo, 'atual' => $atual, 'sugerido' => $sugerido];
    }

    private static function money(?int $cents): ?string
    {
        return $cents === null ? null : 'R$ ' . number_format($cents / 100, 2, ',', '.');
    }

    private static function int(?int $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /** "40h", "40 horas semanais" → "40"; texto sem número fica como está. */
    private static function hours(?string $jornada): ?string
    {
        if ($jornada === null || trim($jornada) === '') {
            return null;
        }

        return preg_match('/\d+/', $jornada, $m) ? $m[0] : mb_strtolower(trim($jornada));
    }
}
