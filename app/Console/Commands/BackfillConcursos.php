<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Collection\RunSource;
use App\Application\Contracts\JobScheduler;
use App\Models\Source;
use Illuminate\Console\Command;

/**
 * Busca inicial. Idempotente e retomável: itens já processados cuja listagem não mudou
 * são pulados, então rodar de novo depois de uma interrupção continua de onde parou.
 */
class BackfillConcursos extends Command
{
    protected $signature = 'concursos:backfill
        {--source=* : slug(s) da fonte (padrão: todas as ativas)}
        {--uf=* : restringe às UFs informadas (ex.: --uf=PR --uf=SC)}
        {--force : baixa o detalhe de novo mesmo que a listagem não tenha mudado}
        {--limit= : máximo de itens por fonte (útil para testar)}
        {--queue : enfileira um job por fonte em vez de rodar aqui}';

    protected $description = 'Varre as fontes e cadastra os concursos abertos/previstos que casam com os critérios';

    public function handle(RunSource $runner, JobScheduler $jobs): int
    {
        $slugs = (array) $this->option('source');
        $ufs = array_values(array_map(static fn($u) => mb_strtoupper((string) $u), (array) $this->option('uf')));
        $limit = $this->option('limit') !== null ? (int) $this->option('limit') : null;

        $sources = Source::query()
            ->when($slugs !== [], fn($q) => $q->whereIn('slug', $slugs), fn($q) => $q->where('ativa', true))
            ->orderBy('prioridade')
            ->get();

        if ($sources->isEmpty()) {
            $this->warn('Nenhuma fonte encontrada (ative fontes no painel ou informe --source).');

            return self::FAILURE;
        }

        $options = ['ufs' => $ufs, 'force' => (bool) $this->option('force'), 'limit' => $limit];
        $rows = [];

        foreach ($sources as $source) {
            if (! $source->ativa) {
                $this->warn("Fonte {$source->slug} está inativa ({$source->disabled_reason}); pulando.");

                continue;
            }

            if ($this->option('queue')) {
                $jobs->runSource($source->id, 'backfill', $options);
                $this->info("Job enfileirado: {$source->slug}");

                continue;
            }

            $this->info("Coletando {$source->nome}...");
            $run = $runner->run($source, 'backfill', $options);
            $rows[] = [
                $source->slug, $run->status->label(), $run->items_read, $run->items_new,
                $run->items_updated, $run->items_skipped, $run->errors_count, round(((int) $run->duration_ms) / 1000) . 's',
            ];
        }

        if ($rows !== []) {
            $this->table(['Fonte', 'Status', 'Lidos', 'Novos', 'Atualizados', 'Pulados', 'Erros', 'Duração'], $rows);
        }

        return self::SUCCESS;
    }
}
