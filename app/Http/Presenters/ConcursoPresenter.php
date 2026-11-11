<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\Filtering\FilterFacts;
use App\Domain\Filtering\CargoFilter;
use App\Domain\Filtering\FilterCriteria;
use App\Domain\Filtering\FilterResult;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\ConcursoSource;
use App\Models\Document;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;

/**
 * Formata concursos para as páginas Inertia (o front recebe só o que precisa).
 */
final class ConcursoPresenter
{
    public function __construct(private readonly CargoFilter $filter) {}

    /** @return array<string, mixed> */
    public function card(Concurso $c, FilterCriteria $criteria, ?UserConcurso $tracking): array
    {
        $cargos = $c->cargos->map(fn(Cargo $cargo) => [
            'cargo' => $cargo,
            'result' => $this->filter->evaluate(FilterFacts::cargo($cargo), FilterFacts::concurso($c), $criteria),
        ]);
        $destaque = $cargos
            ->filter(fn(array $x) => $x['result'] !== FilterResult::NoMatch)
            ->sortByDesc(fn(array $x) => [(int) self::prioritario($x['cargo']), $this->bestSalary($x['cargo'])])
            ->values();

        return [
            ...$this->summary($c),
            'cargos_total' => $c->cargos->count(),
            'cargos_destaque' => $destaque->take(3)->map(fn(array $x) => [
                'nome' => $x['cargo']->nome,
                'is_ti' => $x['cargo']->is_ti,
                'is_tec_enfermagem' => $x['cargo']->is_tec_enfermagem,
                'filtro' => $x['result']->value,
            ])->all(),
            'cargos_destaque_total' => $destaque->count(),
            'tracking' => $this->tracking($tracking),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Concurso $c, FilterCriteria $criteria, ?UserConcurso $tracking): array
    {
        return [
            ...$this->summary($c),
            'resumo' => $c->resumo,
            'numero_edital' => $c->numero_edital,
            'inscricao_inicio' => $c->inscricao_inicio?->toDateString(),
            'data_prova' => $c->data_prova?->toDateString(),
            'taxa_min' => $c->taxa_min_centavos,
            'taxa_max' => $c->taxa_max_centavos,
            'url_edital' => $c->url_edital,
            'url_inscricao' => $c->url_inscricao,
            'url_pagina' => $c->url_pagina,
            'poder' => $c->poder->label(),
            'confianca' => (float) $c->confianca,
            'needs_review' => $c->needs_review,
            'review_reasons' => $c->review_reasons,
            'last_checked_at' => $c->last_checked_at?->toIso8601String(),
            'cargos' => $c->cargos
                ->map(fn(Cargo $cargo) => $this->cargo($cargo, $this->filter->evaluate(FilterFacts::cargo($cargo), FilterFacts::concurso($c), $criteria)))
                ->sortBy([['filtro_ordem', 'asc'], ['prioritario', 'desc'], ['nome', 'asc']])
                ->values()->all(),
            'documents' => $c->documents->map(fn(Document $d) => [
                'id' => $d->id,
                'tipo' => $d->tipo->value,
                'tipo_label' => $d->tipo->label(),
                'titulo' => $d->titulo,
                'url' => $d->url,
            ])->values()->all(),
            'events' => $c->events->sortByDesc('occurred_at')->map(fn(ConcursoEvent $e) => [
                'id' => $e->id,
                'type' => $e->type->value,
                'label' => $e->type->label(),
                'payload' => $e->payload,
                'occurred_at' => $e->occurred_at->toIso8601String(),
                'fonte' => $e->source?->nome,
            ])->values()->all(),
            'sources' => $c->concursoSources->map(fn(ConcursoSource $s) => [
                'nome' => $s->source->nome,
                'url' => $s->url,
                'title' => $s->title,
                'first_seen_at' => $s->first_seen_at->toIso8601String(),
                'last_seen_at' => $s->last_seen_at->toIso8601String(),
            ])->values()->all(),
            'tracking' => $this->tracking($tracking),
        ];
    }

    /** @return array<string, mixed> */
    private function summary(Concurso $c): array
    {
        $fim = $c->inscricao_fim !== null ? CarbonImmutable::parse($c->inscricao_fim) : null;

        return [
            'id' => $c->id,
            'titulo' => $c->titulo,
            'orgao' => $c->orgao->nome,
            'uf' => $c->uf,
            'municipio' => $c->municipio?->nome,
            'esfera' => $c->esfera->value,
            'esfera_label' => $c->esfera->label(),
            'tipo' => $c->getAttribute('tipo'),
            'status' => $c->status->value,
            'status_label' => $c->status->label(),
            'banca' => $c->banca === null ? null : ['id' => $c->banca->id, 'nome' => $c->banca->nome, 'sigla' => $c->banca->sigla],
            'inscricao_fim' => $fim?->toDateString(),
            'dias_restantes' => $fim === null ? null : (int) CarbonImmutable::today()->diffInDays($fim, false),
            'vagas_total' => $c->vagas_total,
            'salario_max' => $c->salario_max_centavos,
            'salario_faixa_min' => $c->getAttribute('salario_faixa_min'),
            'salario_faixa_max' => $c->getAttribute('salario_faixa_max'),
            'has_ti' => $c->has_ti,
            'has_tec_enfermagem' => $c->has_tec_enfermagem,
            'first_seen_at' => $c->first_seen_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function cargo(Cargo $cargo, FilterResult $result): array
    {
        return [
            'id' => $cargo->id,
            'nome' => $cargo->nome,
            'is_ti' => $cargo->is_ti,
            'is_tec_enfermagem' => $cargo->is_tec_enfermagem,
            'prioritario' => self::prioritario($cargo),
            'escolaridade' => $cargo->escolaridade?->value,
            'escolaridade_label' => $cargo->escolaridade?->label(),
            'formacao' => $cargo->formacao?->value,
            'formacao_label' => $cargo->formacao?->label() ?? 'Formação a confirmar',
            'vagas' => $cargo->vagas,
            'cadastro_reserva' => $cargo->cadastro_reserva,
            'salario_base' => $cargo->salario_base,
            'remuneracao_total' => $cargo->remuneracao_total,
            'salario_min' => $cargo->salario_min,
            'salario_max' => $cargo->salario_max,
            'salario_estimado' => $cargo->salario_estimado,
            'jornada' => $cargo->jornada,
            'filtro' => $result->value,
            'filtro_ordem' => match ($result) {
                FilterResult::Match => 0,
                FilterResult::AConfirmar => 1,
                FilterResult::NoMatch => 2,
            },
        ];
    }

    /** @return array<string, mixed>|null */
    private function tracking(?UserConcurso $t): ?array
    {
        return $t === null ? null : [
            'favorito' => $t->favorito,
            'status_pessoal' => $t->status_pessoal?->value,
            'anotacoes' => $t->anotacoes,
        ];
    }

    /** Áreas prioritárias (TI e Técnico em Enfermagem) vêm primeiro. */
    private static function prioritario(Cargo $c): bool
    {
        return $c->is_ti || $c->is_tec_enfermagem;
    }

    private function bestSalary(Cargo $c): int
    {
        return max((int) $c->remuneracao_total, (int) $c->salario_base, (int) $c->salario_max, (int) $c->salario_min);
    }
}
