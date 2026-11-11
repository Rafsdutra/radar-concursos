<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Application\Collection\Contracts\AdapterResolver;
use App\Application\Notifications\AlertMessage;
use App\Application\Notifications\DeliverAlert;
use App\Domain\Enums\NotificationType;
use App\Domain\Enums\UserRole;
use App\Models\Source;
use App\Models\User;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Health check periódico: fonte ativa sem sucesso há mais de N horas avisa os admins
 * (uma vez por episódio: a referência inclui o último sucesso). Falhas de execução e
 * "0 itens" anômalo já avisam na hora (AlertSourceFailure).
 */
final readonly class CheckSourceHealth
{
    public function __construct(
        private AdapterResolver $adapters,
        private DeliverAlert $deliver,
        private ClockInterface $clock,
        private int $maxHoursWithoutSuccess = 24,
    ) {}

    /** @return list<string> slugs das fontes sem sucesso recente */
    public function __invoke(): array
    {
        $now = CarbonImmutable::instance($this->clock->now());
        $stale = [];

        foreach (Source::query()->where('ativa', true)->get() as $source) {
            if (! $this->adapters->supports($source) || $source->last_run_at === null) {
                continue; // nunca rodou: nada a avaliar ainda
            }
            $since = $source->last_success_at ?? $source->created_at;
            if ($since === null || $since->diffInHours($now) < $this->maxHoursWithoutSuccess) {
                continue;
            }

            $stale[] = $source->slug;
            $hours = (int) $since->diffInHours($now);
            $message = new AlertMessage(
                type: NotificationType::FalhaFonte,
                reference: "fonte:{$source->id}:sem-sucesso:" . ($source->last_success_at?->toIso8601String() ?? 'nunca'),
                title: "Fonte sem sucesso há {$hours} h: {$source->nome}",
                body: mb_substr($source->last_error ?? 'Nenhuma coleta concluída com sucesso no período. O layout do site pode ter mudado.', 0, 300),
                path: "/admin/sources/{$source->id}",
            );
            foreach (User::query()->where('role', UserRole::Admin->value)->get() as $admin) {
                ($this->deliver)($admin, $message);
            }
        }

        return $stale;
    }
}
