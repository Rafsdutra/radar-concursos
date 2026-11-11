<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\Document;

/**
 * Monta, a partir da persistência, o snapshot que o ChangeDetector (domínio) compara.
 */
final class ConcursoSnapshotter
{
    /** @return array<string, mixed> */
    public function snapshot(Concurso $concurso): array
    {
        // Sempre recarrega: a relação pode ter sido carregada com colunas parciais.
        $concurso->load(['cargos', 'documents']);

        return [
            'status' => $concurso->status->value,
            'inscricao_inicio' => $concurso->inscricao_inicio?->toDateString(),
            'inscricao_fim' => $concurso->inscricao_fim?->toDateString(),
            'data_prova' => $concurso->data_prova?->toDateString(),
            'taxa_min' => $concurso->taxa_min_centavos,
            'taxa_max' => $concurso->taxa_max_centavos,
            'numero_edital' => $concurso->numero_edital,
            'url_edital' => $concurso->url_edital,
            'banca_id' => $concurso->banca_id,
            'vagas_total' => $concurso->vagas_total,
            'salario_faixa_min' => $concurso->salario_faixa_min,
            'salario_faixa_max' => $concurso->salario_faixa_max,
            'cargos' => $concurso->cargos
                ->sortBy('nome_normalizado')
                ->map(fn(Cargo $c) => [
                    'nome' => $c->nome_normalizado,
                    'vagas' => $c->vagas,
                    'cr' => $c->cadastro_reserva,
                    'escolaridade' => $c->escolaridade?->value,
                    'salario_base' => $c->salario_base,
                    'remuneracao_total' => $c->remuneracao_total,
                    'salario_min' => $c->salario_estimado ? null : $c->salario_min,
                    'salario_max' => $c->salario_estimado ? null : $c->salario_max,
                ])->values()->all(),
            'documentos' => $concurso->documents->map(fn(Document $d) => $d->url)->sort()->values()->all(),
        ];
    }
}
