<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Changes;

/**
 * Uma regra de detecção de mudança entre dois snapshots de concurso
 * (formato em App\Domain\Concursos\Changes\ChangeDetector).
 *
 * Preencher um campo antes desconhecido é enriquecimento, não mudança: as regras só
 * acusam alterações de valores que já existiam (exceto status).
 */
interface ChangeRule
{
    /**
     * @param  array<string, mixed>  $prev
     * @param  array<string, mixed>  $curr
     * @return list<DetectedChange>
     */
    public function detect(array $prev, array $curr): array;
}
