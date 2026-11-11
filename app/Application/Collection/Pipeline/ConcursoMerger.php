<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

use App\Application\Collection\DTO\RawConcurso;
use App\Domain\Concursos\Fingerprint;
use App\Domain\Concursos\StatusResolver;
use App\Models\Concurso;
use App\Models\Orgao;
use Carbon\CarbonImmutable;

/**
 * Etapa 3: cria o concurso ou incorpora a informação nova ao existente.
 * Valores novos não nulos prevalecem; o status só muda por transições válidas da máquina de estados.
 */
final class ConcursoMerger
{
    public function build(RawConcurso $raw, NormalizedConcurso $n, CarbonImmutable $now): Concurso
    {
        $orgao = Orgao::query()->firstOrCreate(
            ['nome_normalizado' => $n->orgaoKey, 'uf' => $n->uf, 'esfera' => $n->esfera],
            ['nome' => $n->orgaoNome, 'poder' => $n->poder, 'municipio_id' => $n->municipioId],
        );

        return new Concurso([
            'orgao_id' => $orgao->id,
            'uf' => $n->uf,
            'esfera' => $n->esfera,
            'poder' => $n->poder,
            'tipo' => $n->tipo,
            'titulo' => $raw->titulo,
            'url_pagina' => $raw->url,
            'fingerprint' => $n->fingerprint,
            'search_text' => '',
            'confianca' => $raw->confianca,
            'first_seen_at' => $now,
        ]);
    }

    public function merge(Concurso $concurso, RawConcurso $raw, NormalizedConcurso $n, ?int $bancaId, CarbonImmutable $now): void
    {
        $created = ! $concurso->exists;
        $this->mergeFields($concurso, $raw, $bancaId, $n->municipioId);

        if (! $created && $raw->confianca > (float) $concurso->confianca) {
            $concurso->confianca = (string) $raw->confianca;
        }

        $computed = StatusResolver::resolve(
            $raw->statusHint,
            $concurso->inscricao_inicio,
            $concurso->inscricao_fim,
            $concurso->data_prova,
            $now->startOfDay(),
        );
        if ($created || ($computed !== $concurso->status && $concurso->status->canTransitionTo($computed))) {
            $concurso->status = $computed;
            $concurso->status_changed_at = $now;
        }

        // Nº de edital descoberto depois: a fingerprint fica mais forte.
        if ($concurso->numero_edital !== null) {
            $concurso->fingerprint = ConcursoNormalizer::fingerprint($n->orgaoKey, $n->uf, $n->tipo, $raw, $now, $concurso->numero_edital);
        }
        $concurso->last_checked_at = $now;
    }

    private function mergeFields(Concurso $concurso, RawConcurso $raw, ?int $bancaId, ?int $municipioId): void
    {
        $incoming = [
            'banca_id' => $bancaId,
            'municipio_id' => $municipioId,
            'numero_edital' => Fingerprint::normalizeEdital($raw->numeroEdital) !== null ? $raw->numeroEdital : null,
            'url_edital' => $raw->urlEdital,
            'url_inscricao' => $raw->urlInscricao,
            'inscricao_inicio' => $raw->inscricaoInicio?->toDateString(),
            'inscricao_fim' => $raw->inscricaoFim?->toDateString(),
            'data_prova' => $raw->dataProva?->toDateString(),
            'taxa_min_centavos' => $raw->taxaMin,
            'taxa_max_centavos' => $raw->taxaMax,
            'resumo' => $raw->resumo !== null ? mb_substr($raw->resumo, 0, 2000) : null,
            'vagas_total' => $raw->vagasTotal,
            'ano' => $raw->ano,
        ];

        if ($raw->salarioFaixa !== null && ! $raw->salarioFaixa->isUnknown()) {
            $incoming['salario_faixa_min'] = $raw->salarioFaixa->min ?? $raw->salarioFaixa->base;
            $incoming['salario_faixa_max'] = $raw->salarioFaixa->max ?? $raw->salarioFaixa->total ?? $raw->salarioFaixa->base;
        }

        // Novo período de inscrição sem data de início: não mantém um início antigo incoerente.
        if ($raw->inscricaoFim !== null && $raw->inscricaoInicio === null
            && $concurso->inscricao_inicio !== null && $concurso->inscricao_inicio->gt($raw->inscricaoFim)) {
            $concurso->inscricao_inicio = null;
        }

        foreach ($incoming as $field => $value) {
            if ($value !== null) {
                $concurso->setAttribute($field, $value);
            }
        }
    }
}
