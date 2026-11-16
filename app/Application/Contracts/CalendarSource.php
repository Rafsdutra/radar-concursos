<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Enums\StatusPessoal;
use App\Domain\Filtering\FilterCriteria;
use App\Models\Concurso;
use Carbon\CarbonImmutable;

/**
 * Porta (lado de leitura): concursos com alguma data (abertura, fim das inscrições ou prova) num período.
 * Traz os concursos com as relações do card; quais datas viram eventos é regra do caso de uso.
 */
interface CalendarSource
{
    /** @return list<Concurso> compatíveis com os critérios (aba padrão da listagem) */
    public function compatible(FilterCriteria $criteria, int $userId, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * Concursos que o usuário acompanha: favoritos (status null) ou com o status pessoal informado.
     *
     * @return list<Concurso>
     */
    public function tracked(int $userId, ?StatusPessoal $status, CarbonImmutable $from, CarbonImmutable $to): array;
}
