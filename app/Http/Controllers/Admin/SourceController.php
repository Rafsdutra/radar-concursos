<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Collection\Contracts\AdapterResolver;
use App\Application\Collection\ManageSources;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Source;
use App\Models\SourceRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SourceController extends Controller
{
    public function __construct(
        private readonly ManageSources $sources,
        private readonly AdapterResolver $adapters,
    ) {}

    public function index(): Response
    {
        $sources = Source::query()
            ->withCount('concursoSources')
            ->orderBy('prioridade')
            ->get()
            ->map(fn(Source $s) => $this->present($s));

        return Inertia::render('Admin/Sources/Index', ['sources' => $sources]);
    }

    public function show(Source $source): Response
    {
        $source->loadCount('concursoSources');

        $runs = $source->runs()
            ->latest('started_at')
            ->limit(50)
            ->get()
            ->map(fn(SourceRun $r) => [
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
            ]);

        $cobertura = (array) ($source->config['cobertura'] ?? []);

        return Inertia::render('Admin/Sources/Show', [
            'source' => $this->present($source),
            'runs' => $runs,
            'cobertura' => array_map(static fn($ids) => count((array) $ids), $cobertura),
        ]);
    }

    public function run(Source $source): RedirectResponse
    {
        try {
            $this->sources->runNow($source);
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Coleta de {$source->nome} enfileirada.");
    }

    public function toggle(Request $request, Source $source): RedirectResponse
    {
        $data = $request->validate([
            'ativa' => ['required', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->sources->setActive($source, (bool) $data['ativa'], $data['motivo'] ?? null);
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $source->ativa ? 'Fonte ativada.' : 'Fonte desativada.');
    }

    /** @return array<string, mixed> */
    private function present(Source $s): array
    {
        $hoursWithoutSuccess = $s->last_success_at?->diffInHours(now());
        $maxHours = (int) config('radar.health.max_hours_without_success', 24);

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
            'concursos_count' => (int) $s->getAttribute('concurso_sources_count'),
            'implemented' => $this->adapters->supports($s),
            // Saúde: ativa e (nunca rodou ainda | sucesso recente e sem falhas seguidas)
            'healthy' => $s->ativa
                && $s->consecutive_failures === 0
                && ($s->last_run_at === null || ($hoursWithoutSuccess !== null && $hoursWithoutSuccess < $maxHours)),
        ];
    }
}
