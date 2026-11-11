<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Domain\Filtering\CargoFacts;
use App\Domain\Filtering\ConcursoFacts;
use App\Models\Cargo;
use App\Models\Concurso;

/**
 * Converte os models de persistência nos fatos que o filtro de domínio avalia.
 */
final class FilterFacts
{
    public static function cargo(Cargo $cargo): CargoFacts
    {
        return new CargoFacts(
            nome: $cargo->nome,
            escolaridade: $cargo->escolaridade,
            isTi: $cargo->is_ti,
            isTecEnfermagem: $cargo->is_tec_enfermagem,
            formacao: $cargo->formacao,
            salarioBase: $cargo->salario_base,
            remuneracaoTotal: $cargo->remuneracao_total,
            salarioMin: $cargo->salario_min,
            salarioMax: $cargo->salario_max,
            salarioEstimado: $cargo->salario_estimado,
        );
    }

    public static function concurso(Concurso $concurso): ConcursoFacts
    {
        return new ConcursoFacts(
            uf: $concurso->uf,
            esfera: $concurso->esfera,
            municipioId: $concurso->municipio_id,
            titulo: $concurso->titulo,
        );
    }
}
