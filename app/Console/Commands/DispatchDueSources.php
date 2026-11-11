<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Contracts\JobScheduler;
use App\Models\Source;
use Illuminate\Console\Command;

class DispatchDueSources extends Command
{
    protected $signature = 'sources:dispatch-due
        {--daily : fontes diárias (diários oficiais), rodadas em horário fixo}
        {--recheck : reverifica o detalhe dos concursos ativos de todas as fontes}';

    protected $description = 'Enfileira a coleta das fontes ativas cuja frequência venceu';

    public function handle(JobScheduler $jobs): int
    {
        $recheck = (bool) $this->option('recheck');
        $daily = (bool) $this->option('daily');

        $sources = Source::query()->active()->where('frequencia_minutos', '>', 0)->get();
        $count = 0;

        foreach ($sources as $source) {
            $isDaily = $source->frequencia_minutos >= 1440;

            $due = match (true) {
                $recheck => true,
                $daily => $isDaily,
                default => ! $isDaily && $source->isDue(),
            };

            if ($due) {
                $jobs->runSource($source->id, $recheck ? 'recheck' : 'schedule', ['recheck' => $recheck]);
                $count++;
            }
        }

        $this->info("{$count} fonte(s) enfileirada(s).");

        return self::SUCCESS;
    }
}
