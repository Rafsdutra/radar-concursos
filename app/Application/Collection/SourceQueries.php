<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Application\Collection\Contracts\AdapterResolver;
use App\Models\Source;

/** Leituras do painel de fontes (lista e detalhe com as últimas execuções). */
final readonly class SourceQueries
{
    private const int RUNS_LIMIT = 50;

    public function __construct(
        private AdapterResolver $adapters,
        private SourceHealthEvaluator $health,
    ) {}

    /** @return list<SourceOverview> */
    public function all(): array
    {
        return array_values(Source::query()
            ->withCount('concursoSources')
            ->orderBy('prioridade')
            ->get()
            ->map(fn(Source $s) => $this->overview($s))
            ->all());
    }

    public function detail(Source $source): SourceDetail
    {
        $source->loadCount('concursoSources');

        $cobertura = array_map(
            static fn($ids) => count((array) $ids),
            (array) ($source->config['cobertura'] ?? []),
        );

        return new SourceDetail(
            overview: $this->overview($source),
            runs: $source->runs()->latest('started_at')->limit(self::RUNS_LIMIT)->get(),
            cobertura: $cobertura,
        );
    }

    private function overview(Source $source): SourceOverview
    {
        return new SourceOverview(
            source: $source,
            implemented: $this->adapters->supports($source),
            healthy: $this->health->isHealthy($source),
            concursosCount: (int) $source->getAttribute('concurso_sources_count'),
        );
    }
}
