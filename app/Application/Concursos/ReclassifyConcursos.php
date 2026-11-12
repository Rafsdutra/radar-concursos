<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\CountCache;
use App\Application\Contracts\InterestCriteriaRepository;
use App\Models\Concurso;

/** Caso de uso: reaplicar os critérios globais a todos os concursos (após o admin mudá-los). */
final readonly class ReclassifyConcursos
{
    public function __construct(
        private ConcursoClassifier $classifier,
        private InterestCriteriaRepository $criteria,
        private CountCache $counts,
    ) {}

    public function __invoke(): int
    {
        $criteria = $this->criteria->get();
        $count = 0;

        Concurso::query()->with(['cargos', 'orgao', 'municipio', 'banca'])->chunkById(100, function ($concursos) use ($criteria, &$count): void {
            foreach ($concursos as $concurso) {
                /** @var Concurso $concurso */
                $this->classifier->classify($concurso, $criteria);
                $concurso->save();
                $count++;
            }
        });
        $this->counts->bump(CountCache::CONCURSOS);

        return $count;
    }
}
