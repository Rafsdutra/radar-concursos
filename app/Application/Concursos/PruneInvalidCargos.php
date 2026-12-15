<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\CountCache;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Concursos\Cargos\NotACargo;
use App\Domain\Enums\DataAuthority;
use App\Models\Cargo;
use App\Models\Concurso;

/**
 * Caso de uso: tira dos concursos os "cargos" que não são cargos (taxa, título de seção, etapa,
 * disciplina da prova, frase da notícia: ver NotACargo), gravados antes do filtro existir. Cargo com campo da revisão manual fica.
 * O concurso que ficar sem cargo ganha o cargo genérico e é reclassificado.
 */
final readonly class PruneInvalidCargos
{
    public function __construct(
        private ConcursoClassifier $classifier,
        private CountCache $counts,
    ) {}

    /** @return list<array{concurso_id: int, cargo_id: int, nome: string}> o que foi (ou seria) removido */
    public function __invoke(bool $apply): array
    {
        $found = [];
        Cargo::query()->select(['id', 'concurso_id', 'nome', 'field_authority', ...Cargo::DADOS_DE_CARGO])->chunkById(500, function ($cargos) use (&$found): void {
            foreach ($cargos as $cargo) {
                /** @var Cargo $cargo */
                $manual = in_array(DataAuthority::Manual->value, (array) ($cargo->field_authority ?? []), true);
                if (! $manual && $cargo->nome !== GenericCargo::NAME && NotACargo::rejects($cargo->nome, $cargo->temVagaOuSalario())) {
                    $found[] = ['concurso_id' => (int) $cargo->concurso_id, 'cargo_id' => (int) $cargo->id, 'nome' => $cargo->nome];
                }
            }
        });

        if (! $apply || $found === []) {
            return $found;
        }

        Cargo::query()->whereIn('id', array_column($found, 'cargo_id'))->delete();
        $ids = array_values(array_unique(array_column($found, 'concurso_id')));
        Concurso::query()->whereIn('id', $ids)->with(['cargos', 'orgao', 'municipio', 'banca'])->each(function (Concurso $concurso): void {
            if ($concurso->cargos->isEmpty()) {
                $concurso->cargos()->create(['nome' => GenericCargo::NAME, 'confianca' => 0.3]);
                $concurso->load('cargos');
            }
            $this->classifier->classify($concurso);
            $concurso->save();
        });
        $this->counts->bump(CountCache::CONCURSOS);

        return $found;
    }
}
