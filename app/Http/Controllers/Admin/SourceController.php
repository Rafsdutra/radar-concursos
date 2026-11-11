<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Collection\ManageSources;
use App\Application\Collection\SourceQueries;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SourcePresenter;
use App\Http\Requests\ToggleSourceRequest;
use App\Models\Source;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Painel de fontes. Regras de negócio violadas viram flash "error" (bootstrap/app.php). */
class SourceController extends Controller
{
    public function __construct(
        private readonly SourceQueries $queries,
        private readonly ManageSources $sources,
        private readonly SourcePresenter $presenter,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Sources/Index', [
            'sources' => array_map($this->presenter->source(...), $this->queries->all()),
        ]);
    }

    public function show(Source $source): Response
    {
        $detail = $this->queries->detail($source);

        return Inertia::render('Admin/Sources/Show', [
            'source' => $this->presenter->source($detail->overview),
            'runs' => $detail->runs->map($this->presenter->run(...))->values(),
            'cobertura' => $detail->cobertura,
        ]);
    }

    public function run(Source $source): RedirectResponse
    {
        $this->sources->runNow($source);

        return back()->with('success', "Coleta de {$source->nome} enfileirada.");
    }

    public function toggle(ToggleSourceRequest $request, Source $source): RedirectResponse
    {
        $this->sources->setActive($source, $request->active(), $request->reason());

        return back()->with('success', $source->ativa ? 'Fonte ativada.' : 'Fonte desativada.');
    }
}
