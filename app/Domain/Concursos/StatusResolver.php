<?php

declare(strict_types=1);

namespace App\Domain\Concursos;

use App\Domain\Enums\ConcursoStatus;
use Carbon\CarbonInterface;

/**
 * Deduz o status a partir das datas conhecidas e do "palpite" da fonte.
 * As datas vencem o palpite, exceto para suspensão/cancelamento/homologação.
 */
final class StatusResolver
{
    public static function resolve(
        ?ConcursoStatus $hint,
        ?CarbonInterface $inicio,
        ?CarbonInterface $fim,
        ?CarbonInterface $prova,
        CarbonInterface $today,
    ): ConcursoStatus {
        if (in_array($hint, [ConcursoStatus::Suspenso, ConcursoStatus::Cancelado, ConcursoStatus::Homologado], true)) {
            return $hint;
        }

        $today = $today->copy()->startOfDay();

        if ($fim !== null) {
            if ($fim->lt($today)) {
                return ($prova !== null && $prova->lt($today)) || $hint === ConcursoStatus::ProvasRealizadas
                    ? ConcursoStatus::ProvasRealizadas
                    : ConcursoStatus::InscricoesEncerradas;
            }

            return $inicio !== null && $inicio->gt($today) ? ConcursoStatus::EditalPublicado : ConcursoStatus::InscricoesAbertas;
        }

        if ($inicio !== null) {
            return $inicio->gt($today) ? ConcursoStatus::EditalPublicado : ConcursoStatus::InscricoesAbertas;
        }

        // Sem datas de inscrição, mas a prova já passou (notícia de resultado de concurso antigo).
        if ($prova !== null && $prova->lt($today)) {
            return ConcursoStatus::ProvasRealizadas;
        }

        return $hint ?? ConcursoStatus::EditalPublicado;
    }
}
