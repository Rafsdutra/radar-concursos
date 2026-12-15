<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Concursos\CargoNameVerdict;

/**
 * Porta: a IA diz quais nomes da lista de cargos de um concurso não são cargos (disciplina da prova,
 * etapa, requisito, critério de avaliação...). Lança exceção em falha de rede/API.
 */
interface CargoNameJudge
{
    /**
     * @param  string  $concurso  título e órgão, para contexto
     * @param  list<string>  $todos  todos os nomes da lista (contexto)
     * @param  non-empty-list<string>  $emDuvida  os que as regras não confirmaram; só eles são julgados
     * @return CargoNameVerdict|null null quando a resposta não serve (recusa, fora do schema)
     */
    public function judge(string $concurso, array $todos, array $emDuvida): ?CargoNameVerdict;
}
