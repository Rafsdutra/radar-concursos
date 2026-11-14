<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\Pipeline\CargoSynchronizer;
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
 * Cargo que o LLM achou e as regras não: preenche se o concurso não tem cargos lidos; senão é conflito.
 */
final class ReconcileExtraction
{
    /** @var list<array{campo: string, cargo: string|null, atual: string|null, sugerido: string|null}> */
    private array $conflicts = [];

    private int $filled = 0;

    private int $agreed = 0;

    /** @param  array<string, mixed>  $payload  formato de EditalSchema */
    public function __invoke(Concurso $concurso, array $payload, string $url): Reconciliation
    {
        $concurso->loadMissing(['orgao', 'municipio', 'cargos']);
        $this->conflicts = [];
        $this->filled = 0;
        $this->agreed = 0;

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

        $cargos = $this->cargos($concurso, $raw->cargos);
        $hasFill = $cargos !== [] || array_filter($fill, static fn($v) => $v !== null) !== [];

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

        return new Reconciliation($fills, $this->conflicts, $this->filled, $this->agreed);
    }

    /**
     * @param  list<RawCargo>  $suggested
     * @return list<RawCargo> cargos (parciais) a aplicar
     */
    private function cargos(Concurso $concurso, array $suggested): array
    {
        $placeholder = TextNormalizer::normalize(CargoSynchronizer::PLACEHOLDER);
        /** @var array<string, Cargo> $known */
        $known = [];
        foreach ($concurso->cargos as $cargo) {
            if ($cargo->nome_normalizado !== $placeholder) {
                $known[$cargo->nome_normalizado] = $cargo;
            }
        }

        $out = [];
        $seen = [];
        foreach ($suggested as $rc) {
            $key = TextNormalizer::normalize($rc->nome);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $cargo = $known[$key] ?? null;

            if ($cargo === null) {
                if ($known === []) {
                    $out[] = $rc; // as regras não leram nenhum cargo: o quadro inteiro vem do LLM
                    $this->filled++;
                } else {
                    $this->conflict('Cargo não lido pelas regras', $rc->nome, null, 'incluir');
                }

                continue;
            }

            $partial = $this->cargoFields($cargo, $rc);
            if ($partial !== null) {
                $out[] = $partial;
            }
        }

        return $out;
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

        $ownSalary = ! $cargo->salario_estimado && ! $cargo->salario_desconhecido ? ($cargo->remuneracao_total ?? $cargo->salario_base) : null;
        $suggestedSalary = $rc->salario === null ? null : ($rc->salario->total ?? $rc->salario->base);
        $salario = $this->decide($stamps, 'salario', 'Salário', $nome, self::money($ownSalary), self::money($suggestedSalary));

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
