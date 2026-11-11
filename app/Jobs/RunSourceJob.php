<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Collection\RunSource;
use App\Models\Source;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Uma execução de uma fonte. Cada fonte roda no seu próprio job (na fila "scraping"),
 * então uma fonte quebrada não derruba as outras. Único por fonte: nunca há duas
 * execuções simultâneas da mesma fonte.
 */
class RunSourceJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    /** @param  array{ufs?: list<string>, force?: bool, recheck?: bool, limit?: int|null}  $options */
    public function __construct(
        public readonly int $sourceId,
        public readonly string $trigger = 'schedule',
        public readonly array $options = [],
    ) {
        $this->onQueue('scraping');
    }

    public function uniqueId(): string
    {
        return (string) $this->sourceId;
    }

    public function handle(RunSource $runner): void
    {
        $source = Source::query()->find($this->sourceId);
        if ($source === null) {
            return;
        }

        $runner->run($source, $this->trigger, $this->options);
    }
}
