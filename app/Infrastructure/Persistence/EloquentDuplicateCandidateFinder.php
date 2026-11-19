<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\DuplicateCandidateFinder;
use App\Domain\Concursos\Dedup\DuplicateCandidate;
use App\Domain\Concursos\Dedup\DuplicatePolicy;
use App\Domain\Enums\ConcursoStatus;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoSource;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Candidatos a duplicata via PostgreSQL (pg_trgm sobre o nome normalizado do órgão). */
final class EloquentDuplicateCandidateFinder implements DuplicateCandidateFinder
{
    public function linkedTo(int $sourceId, string $url): ?int
    {
        $id = ConcursoSource::query()->where('source_id', $sourceId)->where('url', $url)->value('concurso_id');

        return $id === null ? null : (int) $id;
    }

    public function byFingerprint(string $fingerprint): ?int
    {
        $id = Concurso::query()->where('fingerprint', $fingerprint)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function similar(string $orgaoKey, ?string $uf, CarbonImmutable $since, ?CarbonImmutable $dataProva = null, ?int $salarioFaixaMax = null): array
    {
        return Concurso::query()
            ->select('concursos.*', 'orgaos.nome_normalizado as orgao_key', DB::raw('similarity(orgaos.nome_normalizado, ?) as orgao_sim'))
            ->addBinding($orgaoKey, 'select')
            ->join('orgaos', 'orgaos.id', '=', 'concursos.orgao_id')
            ->where(function ($q) use ($orgaoKey, $dataProva, $salarioFaixaMax): void {
                $q->whereRaw('similarity(orgaos.nome_normalizado, ?) >= ?', [$orgaoKey, DuplicatePolicy::MIN_ORGAO_SIMILARITY]);
                if ($dataProva !== null && $salarioFaixaMax !== null) {
                    // Assinatura: mesma prova e mesmo teto, com o órgão escrito de outro jeito.
                    $q->orWhere(fn($s) => $s->whereDate('concursos.data_prova', $dataProva->toDateString())
                        ->where('concursos.salario_faixa_max', $salarioFaixaMax));
                }
            })
            ->when($uf !== null, fn($q) => $q->where('concursos.uf', $uf), fn($q) => $q->whereNull('concursos.uf'))
            ->whereNotIn('concursos.status', [ConcursoStatus::Homologado->value, ConcursoStatus::Cancelado->value])
            ->where('concursos.first_seen_at', '>=', $since)
            ->with(['cargos:id,concurso_id,nome_normalizado', 'sources:id'])
            ->orderByDesc('orgao_sim')
            ->limit(10)
            ->get()
            ->map(fn(Concurso $c) => new DuplicateCandidate(
                concursoId: $c->id,
                orgaoSimilarity: (float) $c->getAttribute('orgao_sim'),
                tipo: $c->tipo,
                numeroEdital: $c->numero_edital,
                inscricaoFim: $c->inscricao_fim !== null ? CarbonImmutable::parse($c->inscricao_fim) : null,
                cargoKeys: $c->cargos->map(fn(Cargo $cargo) => $cargo->nome_normalizado)->values()->all(),
                orgaoKey: (string) $c->getAttribute('orgao_key'),
                sourceIds: $c->sources->map(fn(Source $s) => $s->id)->unique()->values()->all(),
                dataProva: $c->data_prova !== null ? CarbonImmutable::parse($c->data_prova) : null,
                salarioFaixaMax: $c->salario_faixa_max,
            ))
            ->values()
            ->all();
    }
}
