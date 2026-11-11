<?php

declare(strict_types=1);

namespace App\Application\Dashboard;

use App\Domain\Filtering\FilterCriteria;
use App\Models\Concurso;
use App\Models\FilterProfile;
use App\Models\UserConcurso;
use Illuminate\Support\Collection;

final readonly class DashboardData
{
    /**
     * @param  array{novos_24h: int, novos_7d: int, inscricoes_abertas: int, prazos_semana: int, a_confirmar: int, favoritos: int}  $stats
     * @param  Collection<int, Concurso>  $prazos
     * @param  Collection<int, Concurso>  $favoritos
     * @param  Collection<int, UserConcurso>  $trackings  indexado por concurso_id
     * @param  list<array{uf: string, total: int}>  $porUf  UFs monitoradas + "BR" (nacionais)
     */
    public function __construct(
        public FilterCriteria $criteria,
        public ?FilterProfile $profile,
        public array $stats,
        public Collection $prazos,
        public Collection $favoritos,
        public Collection $trackings,
        public array $porUf,
    ) {}
}
