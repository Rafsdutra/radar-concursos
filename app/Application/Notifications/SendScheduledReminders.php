<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Domain\Enums\StatusPessoal;
use App\Models\User;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * Lembretes diários (dias configuráveis por usuário, padrão 7, 3 e 1):
 * - prazo de inscrição terminando, para concursos favoritados ou marcados como "interessado";
 * - prova se aproximando, para concursos marcados como "inscrito".
 * A referência inclui a data, então rodar de novo no mesmo dia não duplica.
 */
final readonly class SendScheduledReminders
{
    public function __construct(
        private ConcursoAlertFactory $messages,
        private DeliverAlert $deliver,
        private ClockInterface $clock,
    ) {}

    /** @return int alertas gerados */
    public function __invoke(): int
    {
        $alerts = 0;
        $users = User::query()->whereHas('trackedConcursos')->get();

        foreach ($users as $user) {
            $today = CarbonImmutable::instance($this->clock->now())
                ->setTimezone(new DateTimeZone($user->timezone ?: 'America/Sao_Paulo'))
                ->startOfDay();
            $days = array_values(array_unique(array_map('intval', $user->reminderDays())));
            $dates = array_map(static fn(int $d) => $today->addDays($d)->toDateString(), $days);
            if ($dates === []) {
                continue;
            }

            $trackings = UserConcurso::query()
                ->where('user_id', $user->id)
                ->with(['concurso' => fn($q) => $q->with('orgao')])
                ->whereHas('concurso', fn($q) => $q->whereIn('inscricao_fim', $dates)->orWhereIn('data_prova', $dates))
                ->get();

            foreach ($trackings as $t) {
                $concurso = $t->concurso;
                $status = $t->status_pessoal;
                if ($status === StatusPessoal::Descartado) {
                    continue;
                }

                $fim = $concurso->inscricao_fim?->toDateString();
                if ($fim !== null && in_array($fim, $dates, true)
                    && ($t->favorito || $status === StatusPessoal::Interessado)
                    && $status !== StatusPessoal::Inscrito) {
                    ($this->deliver)($user, $this->messages->deadline($concurso, $this->diff($today, $fim)));
                    $alerts++;
                }

                $prova = $concurso->data_prova?->toDateString();
                if ($prova !== null && in_array($prova, $dates, true) && $status === StatusPessoal::Inscrito) {
                    ($this->deliver)($user, $this->messages->exam($concurso, $this->diff($today, $prova)));
                    $alerts++;
                }
            }
        }

        return $alerts;
    }

    private function diff(CarbonImmutable $today, string $date): int
    {
        return (int) $today->diffInDays(CarbonImmutable::parse($date, $today->getTimezone())->startOfDay());
    }
}
