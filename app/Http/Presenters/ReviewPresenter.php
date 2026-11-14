<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoSource;
use App\Models\Document;
use App\Models\ExtractionSuggestion;

/** Formato das telas da fila de revisão (valores em reais para o formulário). */
final class ReviewPresenter
{
    private const int TEXT_EXCERPT = 6000;

    /** @return array<string, mixed> */
    public function row(Concurso $c): array
    {
        return [
            'id' => $c->id,
            'orgao' => $c->orgao->nome,
            'titulo' => $c->titulo,
            'uf' => $c->uf,
            'status_label' => $c->status->label(),
            'review_reasons' => $c->review_reasons,
            'cargos_count' => (int) $c->getAttribute('cargos_count'),
            'confianca' => (float) $c->confianca,
            'has_a_confirmar' => $c->has_a_confirmar,
            'prioritario' => $c->has_ti || $c->has_tec_enfermagem,
            'first_seen_at' => $c->first_seen_at->toIso8601String(),
        ];
    }

    /**
     * @param  list<ExtractionSuggestion>  $suggestions
     * @return array<string, mixed>
     */
    public function detail(Concurso $c, array $suggestions): array
    {
        return [
            'id' => $c->id,
            'orgao' => $c->orgao->nome,
            'titulo' => $c->titulo,
            'uf' => $c->uf,
            'municipio' => $c->municipio?->nome,
            'banca' => $c->banca?->nome,
            'status_label' => $c->status->label(),
            'review_reasons' => $c->review_reasons,
            'reviewed_at' => $c->reviewed_at?->toIso8601String(),
            'url_pagina' => $c->url_pagina,
            'form' => [
                'inscricao_inicio' => $c->inscricao_inicio?->toDateString(),
                'inscricao_fim' => $c->inscricao_fim?->toDateString(),
                'data_prova' => $c->data_prova?->toDateString(),
                'numero_edital' => $c->numero_edital,
                'vagas_total' => $c->vagas_total,
                'mark_reviewed' => true,
                'cargos' => $c->cargos->map(fn(Cargo $cargo) => [
                    'id' => $cargo->id,
                    'nome' => $cargo->nome,
                    'escolaridade' => $cargo->escolaridade?->value,
                    'formacao' => ($cargo->formacao_declarada ?? $cargo->formacao)?->value,
                    'vagas' => $cargo->vagas,
                    'cadastro_reserva' => $cargo->cadastro_reserva,
                    'salario_base' => $cargo->salario_base === null ? null : $cargo->salario_base / 100,
                    'remuneracao_total' => $cargo->remuneracao_total === null ? null : $cargo->remuneracao_total / 100,
                    'salario_faixa' => $cargo->salario_estimado ? [$cargo->salario_min, $cargo->salario_max] : null,
                    'jornada' => $cargo->jornada,
                    'remove' => false,
                ])->values()->all(),
            ],
            'documents' => $c->documents->map(fn(Document $d) => [
                'id' => $d->id,
                'tipo' => $d->tipo->label(),
                'titulo' => $d->titulo,
                'url' => $d->url,
                'status' => $d->status,
                'error' => $d->error,
                'extractor' => $d->extractor,
                'excerpt' => $d->texto === null ? null : mb_substr($d->texto, 0, self::TEXT_EXCERPT),
                'text_length' => $d->texto === null ? 0 : mb_strlen($d->texto),
            ])->values()->all(),
            'sources' => $c->concursoSources->map(fn(ConcursoSource $s) => [
                'nome' => $s->source->nome, 'url' => $s->url,
            ])->values()->all(),
            'suggestions' => array_map(fn(ExtractionSuggestion $s) => [
                'id' => $s->id,
                'provider' => $s->provider,
                'model' => $s->model,
                'payload' => $s->payload,
                'auto_applied' => $s->auto_applied,
                'conflicts' => $s->conflicts ?? [],
                'created_at' => $s->created_at->toIso8601String(),
            ], $suggestions),
        ];
    }
}
