<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\Concursos\DuplicatePair;
use App\Domain\Concursos\Duplicates\DuplicateSignals;
use App\Domain\Concursos\TitleSignals;
use App\Models\Cargo;
use App\Models\Concurso;

/** Pares do relatório de duplicados no formato da página Admin → Duplicados. */
final class DuplicatePresenter
{
    private const array SIGNAL_LABELS = [
        DuplicateSignals::EDITAL => 'Mesmo edital',
        DuplicateSignals::PROVA => 'Mesma data de prova',
        DuplicateSignals::FIM => 'Mesmo fim de inscrições',
        DuplicateSignals::CARGOS => 'Cargos em comum',
    ];

    private const int MAX_CARGOS = 15;

    /** @return array<string, mixed> */
    public function pair(DuplicatePair $p): array
    {
        return [
            'key' => $p->a->id . '-' . $p->b->id,
            'orgao' => $p->a->orgao?->nome,
            'sinais' => array_map(fn(string $s) => ['code' => $s, 'label' => self::SIGNAL_LABELS[$s] ?? $s], $p->signals),
            'cargos_em_comum' => $p->cargosEmComum,
            'mesmo_tipo' => $p->a->tipo === $p->b->tipo,
            'a' => $this->side($p->a),
            'b' => $this->side($p->b),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function tipos(): array
    {
        return [
            ['value' => TitleSignals::TIPO_CONCURSO, 'label' => 'Concurso público'],
            ['value' => TitleSignals::TIPO_SELETIVO, 'label' => 'Processo seletivo'],
        ];
    }

    /** @return array<string, mixed> */
    private function side(Concurso $c): array
    {
        return [
            'id' => $c->id,
            'titulo' => $c->titulo,
            'tipo' => $c->tipo,
            'tipo_label' => $c->tipo === TitleSignals::TIPO_SELETIVO ? 'Processo seletivo' : 'Concurso público',
            'status_label' => $c->status->label(),
            'numero_edital' => $c->numero_edital,
            'local' => $c->municipio !== null ? "{$c->municipio->nome}/{$c->uf}" : $c->uf,
            'inscricao_inicio' => $c->inscricao_inicio?->toDateString(),
            'inscricao_fim' => $c->inscricao_fim?->toDateString(),
            'data_prova' => $c->data_prova?->toDateString(),
            'vagas_total' => $c->vagas_total,
            'fontes' => (int) $c->getAttribute('sources_count'),
            'cargos_total' => $c->cargos->count(),
            'cargos' => $c->cargos->take(self::MAX_CARGOS)->map(fn(Cargo $g) => $g->nome)->values()->all(),
            'first_seen_at' => $c->first_seen_at->toIso8601String(),
        ];
    }
}
