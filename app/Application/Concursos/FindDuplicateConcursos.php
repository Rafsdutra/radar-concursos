<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Concursos\Duplicates\DuplicateProfile;
use App\Domain\Concursos\Duplicates\DuplicateSignals;
use App\Domain\Concursos\Fingerprint;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoDuplicateDismissal;

/**
 * Caso de uso: pares de concursos em andamento do mesmo órgão que parecem o mesmo certame
 * (Admin → Duplicados). Pares marcados como "não são o mesmo" não voltam.
 */
final readonly class FindDuplicateConcursos
{
    /** @return list<DuplicatePair> mais sinais primeiro, depois os mais recentes */
    public function __invoke(): array
    {
        $dismissed = [];
        foreach (ConcursoDuplicateDismissal::query()->get(['concurso_a_id', 'concurso_b_id']) as $d) {
            $dismissed[$d->concurso_a_id . '-' . $d->concurso_b_id] = true;
        }

        $concursos = Concurso::query()
            ->whereNotIn('status', [ConcursoStatus::Homologado->value, ConcursoStatus::Cancelado->value])
            ->whereIn('orgao_id', Concurso::query()
                ->select('orgao_id')
                ->whereNotIn('status', [ConcursoStatus::Homologado->value, ConcursoStatus::Cancelado->value])
                ->groupBy('orgao_id')
                ->havingRaw('count(*) > 1'))
            ->with(['orgao', 'municipio', 'cargos' => fn($q) => $q->orderBy('id')])
            ->withCount('sources')
            ->orderBy('id')
            ->get();

        $generic = TextNormalizer::normalize(GenericCargo::NAME);
        $profiles = [];
        foreach ($concursos as $c) {
            $profiles[$c->id] = new DuplicateProfile(
                Fingerprint::normalizeEdital($c->numero_edital),
                $c->inscricao_fim?->toDateString(),
                $c->data_prova?->toDateString(),
                array_values(array_filter(
                    $c->cargos->map(fn(Cargo $g) => TextNormalizer::normalize($g->nome))->all(),
                    fn(string $n) => $n !== $generic,
                )),
            );
        }

        $pairs = [];
        foreach ($concursos->groupBy('orgao_id') as $grupo) {
            /** @var list<Concurso> $lista */
            $lista = $grupo->values()->all();
            foreach ($lista as $i => $a) {
                foreach (array_slice($lista, $i + 1) as $b) {
                    if (isset($dismissed[$a->id . '-' . $b->id])) {
                        continue;
                    }
                    $signals = DuplicateSignals::between($profiles[$a->id], $profiles[$b->id]);
                    if ($signals !== []) {
                        $pairs[] = new DuplicatePair($a, $b, $signals, DuplicateSignals::commonCargos($profiles[$a->id], $profiles[$b->id]));
                    }
                }
            }
        }

        usort($pairs, fn(DuplicatePair $x, DuplicatePair $y) => [count($y->signals), $y->b->id] <=> [count($x->signals), $x->b->id]);

        return $pairs;
    }
}
