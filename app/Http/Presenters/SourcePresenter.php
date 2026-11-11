<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\Collection\SourceOverview;
use App\Models\SourceRun;

/** Fontes e execuções no formato do painel admin. */
final class SourcePresenter
{
    /** @return array<string, mixed> */
    public function source(SourceOverview $o): array
    {
        $s = $o->source;

        return [
            'id' => $s->id,
            'slug' => $s->slug,
            'nome' => $s->nome,
            'tipo' => $s->tipo->value,
            'tipo_label' => $s->tipo->label(),
            'base_url' => $s->base_url,
            'ativa' => $s->ativa,
            'frequencia_minutos' => $s->frequencia_minutos,
            'disabled_reason' => $s->disabled_reason,
            'last_run_at' => $s->last_run_at?->toIso8601String(),
            'last_success_at' => $s->last_success_at?->toIso8601String(),
            'last_error' => $s->last_error,
            'consecutive_failures' => $s->consecutive_failures,
            'concursos_count' => $o->concursosCount,
            'implemented' => $o->implemented,
            'healthy' => $o->healthy,
        ];
    }

    /** @return array<string, mixed> */
    public function run(SourceRun $r): array
    {
        return [
            'id' => $r->id,
            'trigger' => $r->trigger,
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'started_at' => $r->started_at->toIso8601String(),
            'duration_ms' => $r->duration_ms,
            'items_read' => $r->items_read,
            'items_new' => $r->items_new,
            'items_updated' => $r->items_updated,
            'items_skipped' => $r->items_skipped,
            'errors_count' => $r->errors_count,
            'errors' => $r->errors,
        ];
    }
}
