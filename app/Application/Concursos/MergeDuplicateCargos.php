<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\CountCache;
use App\Application\Contracts\TransactionRunner;
use App\Domain\Concursos\Cargos\CargoName;
use App\Models\Cargo;
use App\Models\Concurso;

/**
 * Caso de uso: junta os cargos de um mesmo concurso que são o mesmo cargo escrito com e sem sigla
 * ("Analista de Conteúdo e IA" × "Analista de Conteúdo e Inteligência Artificial"), gravados antes de
 * a coleta comparar pela identidade (CargoName::identity). As regras de fusão são as do CargoMerger:
 * fica o de maior autoridade (empate: o nome por extenso), com os campos vazios completados pelo outro.
 */
final readonly class MergeDuplicateCargos
{
    public function __construct(
        private CargoMerger $merger,
        private TransactionRunner $transactions,
        private CountCache $counts,
    ) {}

    /** @return list<array{concurso_id: int, nomes: list<string>}> os grupos juntados (ou a juntar) */
    public function __invoke(bool $apply): array
    {
        /** @var array<string, list<int>> $groups */
        $groups = [];
        Cargo::query()->select(['id', 'concurso_id', 'nome_normalizado'])->chunkById(1000, function ($cargos) use (&$groups): void {
            foreach ($cargos as $cargo) {
                /** @var Cargo $cargo */
                $groups[$cargo->concurso_id . '|' . CargoName::identity($cargo->nome_normalizado)][] = (int) $cargo->id;
            }
        });

        $found = [];
        foreach (array_filter($groups, static fn(array $ids) => count($ids) > 1) as $ids) {
            // O nome por extenso primeiro: é o que fica no empate.
            /** @var list<Cargo> $cargos */
            $cargos = Cargo::query()->whereIn('id', $ids)->get()
                ->sortByDesc(static fn(Cargo $c) => mb_strlen($c->nome))->values()->all();
            $keep = array_shift($cargos);
            if ($keep === null) {
                continue;
            }
            $found[] = [
                'concurso_id' => (int) $keep->concurso_id,
                'nomes' => [$keep->nome, ...array_map(static fn(Cargo $c) => $c->nome, $cargos)],
            ];
            if (! $apply) {
                continue;
            }

            $this->transactions->run(function () use ($keep, $cargos): void {
                $concurso = Concurso::query()->findOrFail($keep->concurso_id);
                foreach ($cargos as $other) {
                    $this->merger->merge($concurso, [$keep], [$other]);
                    // Se o outro venceu (autoridade maior), é ele que segue para a próxima fusão.
                    $keep = $keep->exists ? $keep : $other;
                }
            });
        }

        if ($apply && $found !== []) {
            $this->counts->bump(CountCache::CONCURSOS);
        }

        return $found;
    }
}
