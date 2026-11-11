<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Application\Collection\Contracts\AdapterResolver;
use App\Application\Contracts\JobScheduler;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Models\Source;

/** Casos de uso do admin sobre as fontes: rodar agora e ativar/desativar. */
final readonly class ManageSources
{
    public function __construct(
        private AdapterResolver $adapters,
        private JobScheduler $jobs,
    ) {}

    public function runNow(Source $source): void
    {
        if (! $this->adapters->supports($source)) {
            throw new BusinessRuleViolation('Adapter desta fonte ainda não foi implementado.');
        }

        $this->jobs->runSource($source->id, 'manual');
    }

    public function setActive(Source $source, bool $active, ?string $reason = null): void
    {
        if ($active && ! $this->adapters->supports($source)) {
            throw new BusinessRuleViolation('Não é possível ativar: adapter não implementado.');
        }

        $source->ativa = $active;
        $source->disabled_reason = $active ? null : ($reason ?? 'Desativada pelo administrador');
        if ($active) {
            $source->consecutive_failures = 0;
        }
        $source->save();
    }
}
