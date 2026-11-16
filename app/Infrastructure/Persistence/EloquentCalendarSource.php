<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Concursos\ListConcursos;
use App\Application\Contracts\CalendarSource;
use App\Application\Contracts\ConcursoSearch;
use App\Domain\Enums\StatusPessoal;
use App\Domain\Filtering\FilterCriteria;
use App\Models\Concurso;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Concursos do calendário em SQL: reaproveita a busca da listagem (compatíveis) ou o acompanhamento do usuário. */
final readonly class EloquentCalendarSource implements CalendarSource
{
    private const int LIMIT = 500;

    public function __construct(private ConcursoSearch $search) {}

    public function compatible(FilterCriteria $criteria, int $userId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = $this->search->build(['tab' => ConcursoSearch::TAB_PADRAO, 'status' => ['todos']], $criteria, $userId)->reorder();

        return $this->inPeriod($query, $from, $to);
    }

    public function tracked(int $userId, ?StatusPessoal $status, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = UserConcurso::query()->where('user_id', $userId)
            ->when($status === null, fn($q) => $q->where('favorito', true))
            ->when($status !== null, fn($q) => $q->where('status_pessoal', $status?->value))
            ->select('concurso_id');

        return $this->inPeriod(Concurso::query()->whereIn('concursos.id', $ids), $from, $to);
    }

    /**
     * @param  Builder<Concurso>  $query
     * @return list<Concurso>
     */
    private function inPeriod(Builder $query, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $range = [$from->toDateString(), $to->toDateString()];

        return array_values($query
            ->where(fn(Builder $q) => $q->whereBetween('concursos.inscricao_inicio', $range)
                ->orWhereBetween('concursos.inscricao_fim', $range)
                ->orWhereBetween('concursos.data_prova', $range))
            ->with(ListConcursos::CARD_RELATIONS)
            ->limit(self::LIMIT)
            ->get()->all());
    }
}
