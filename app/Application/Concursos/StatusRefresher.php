<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Application\Contracts\CountCache;
use App\Application\Contracts\TransactionRunner;
use App\Domain\Concursos\StatusResolver;
use App\Domain\Enums\ConcursoStatus;
use App\Models\Concurso;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Caso de uso: transições que dependem só da passagem do tempo (edital publicado →
 * inscrições abertas → encerradas → provas realizadas), sem precisar de nova coleta.
 */
final readonly class StatusRefresher
{
    private const array TIME_DRIVEN = [
        ConcursoStatus::EditalPublicado,
        ConcursoStatus::InscricoesAbertas,
        ConcursoStatus::InscricoesEncerradas,
    ];

    public function __construct(
        private ChangeRecorder $changes,
        private TransactionRunner $transactions,
        private ClockInterface $clock,
        private CountCache $counts,
    ) {}

    public function refresh(?CarbonImmutable $today = null): int
    {
        $now = CarbonImmutable::instance($this->clock->now());
        $today ??= $now->startOfDay();
        $count = 0;

        Concurso::query()
            ->whereIn('status', array_map(static fn(ConcursoStatus $s) => $s->value, self::TIME_DRIVEN))
            // Também os que só têm a data da prova (notícia de resultado): a prova passou, provas realizadas.
            ->where(fn($q) => $q->whereNotNull('inscricao_inicio')->orWhereNotNull('inscricao_fim')->orWhereNotNull('data_prova'))
            ->chunkById(200, function ($concursos) use ($today, $now, &$count): void {
                foreach ($concursos as $concurso) {
                    /** @var Concurso $concurso */
                    // O status atual é o palpite: sem datas de inscrição e com a prova por vir, ele fica.
                    $computed = StatusResolver::resolve($concurso->status, $concurso->inscricao_inicio, $concurso->inscricao_fim, $concurso->data_prova, $today);
                    if ($computed === $concurso->status || ! $concurso->status->canTransitionTo($computed)) {
                        continue;
                    }

                    $this->transactions->run(function () use ($concurso, $computed, $now): void {
                        $before = $this->changes->snapshot($concurso);
                        $concurso->status = $computed;
                        $concurso->status_changed_at = $now;
                        $concurso->save();
                        $this->changes->record($concurso, $before, $now);
                    });
                    $count++;
                }
            });

        if ($count > 0) {
            $this->counts->bump(CountCache::CONCURSOS);
        }

        return $count;
    }
}
