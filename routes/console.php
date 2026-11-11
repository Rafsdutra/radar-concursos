<?php

declare(strict_types=1);

use App\Application\Concursos\ReclassifyConcursos;
use App\Application\Concursos\StatusRefresher;
use App\Models\Concurso;
use App\Models\ConcursoVersion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('concursos:refresh-status', function (StatusRefresher $refresher) {
    $this->info($refresher->refresh() . ' concurso(s) com status atualizado pelo calendário.');
})->purpose('Atualiza status que dependem só das datas (inscrições abertas/encerradas)');

Artisan::command('concursos:reclassify', function (ReclassifyConcursos $reclassify) {
    $this->info($reclassify() . ' concurso(s) reclassificado(s).');
})->purpose('Reaplica os critérios de interesse a todos os cargos (após mudar os critérios)');

Artisan::command('concursos:prune-versions {--days=180}', function () {
    $cutoff = now()->subDays((int) $this->option('days'));
    // Mantém sempre a versão mais recente de cada concurso.
    $deleted = ConcursoVersion::query()
        ->where('created_at', '<', $cutoff)
        ->whereNotIn('id', DB::table('concurso_versions')->selectRaw('max(id)')->groupBy('concurso_id'))
        ->delete();
    $this->info("{$deleted} snapshot(s) antigo(s) removido(s).");
})->purpose('Remove snapshots antigos de concursos');

// --- Agendamento (America/Sao_Paulo) ---------------------------------------
Schedule::command('sources:dispatch-due')->everyTenMinutes()->withoutOverlapping();
Schedule::command('sources:dispatch-due --daily')->dailyAt('07:30');
Schedule::command('sources:dispatch-due --recheck')->dailyAt('05:00');
Schedule::command('concursos:refresh-status')->dailyAt('00:10');
Schedule::command('concursos:prune-versions')->weeklyOn(0, '03:00');
Schedule::command('horizon:snapshot')->everyFiveMinutes();
