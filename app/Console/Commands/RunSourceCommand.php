<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Collection\RunSource;
use App\Application\Contracts\JobScheduler;
use App\Models\Source;
use Illuminate\Console\Command;

class RunSourceCommand extends Command
{
    protected $signature = 'sources:run {source : slug da fonte} {--force} {--sync : roda aqui em vez de enfileirar}';

    protected $description = 'Roda uma fonte agora (mesmo efeito do botão "rodar agora" do painel)';

    public function handle(RunSource $runner, JobScheduler $jobs): int
    {
        $source = Source::query()->where('slug', $this->argument('source'))->first();
        if ($source === null) {
            $this->error('Fonte não encontrada.');

            return self::FAILURE;
        }

        $options = ['force' => (bool) $this->option('force')];
        if ($this->option('sync')) {
            $run = $runner->run($source, 'manual', $options);
            $this->info("{$run->status->label()}: {$run->items_read} lidos, {$run->items_new} novos, {$run->errors_count} erros.");

            return self::SUCCESS;
        }

        $jobs->runSource($source->id, 'manual', $options);
        $this->info('Job enfileirado.');

        return self::SUCCESS;
    }
}
