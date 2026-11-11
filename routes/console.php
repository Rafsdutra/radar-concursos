<?php

declare(strict_types=1);

use App\Application\Concursos\ReclassifyConcursos;
use App\Application\Concursos\StatusRefresher;
use App\Application\Notifications\DispatchConcursoEvents;
use App\Application\Notifications\FlushDeferredAlerts;
use App\Application\Notifications\SendDailyDigests;
use App\Application\Notifications\SendScheduledReminders;
use App\Jobs\DispatchAlertsJob;
use App\Jobs\SendDigestsJob;
use App\Jobs\SendRemindersJob;
use App\Models\Concurso;
use App\Models\ConcursoVersion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('alerts:dispatch', function (DispatchConcursoEvents $dispatch, FlushDeferredAlerts $flush) {
    $r = $dispatch();
    $this->info($r === null ? 'Outro processo já está despachando.' : "{$r['events']} evento(s), {$r['alerts']} alerta(s).");
    $this->info($flush() . ' push(es) adiado(s) enviado(s).');
})->purpose('Transforma eventos de concurso pendentes em alertas (normalmente roda pela fila)');

Artisan::command('alerts:reminders', function (SendScheduledReminders $reminders) {
    $this->info($reminders() . ' lembrete(s) gerado(s).');
})->purpose('Lembretes de prazo de inscrição e de prova');

Artisan::command('alerts:digest {--force : envia agora, ignorando o horário de cada usuário}', function (SendDailyDigests $digests) {
    $this->info($digests((bool) $this->option('force')) . ' resumo(s) enviado(s).');
})->purpose('Resumo diário por e-mail');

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

// Alertas: eventos novos e pushes adiados (também disparado ao fim de cada coleta),
// lembretes de prazo/prova e resumo diário (cada usuário no seu horário).
Schedule::job(new DispatchAlertsJob())->everyFiveMinutes()->name('alerts:dispatch');
Schedule::job(new SendRemindersJob())->dailyAt('08:00')->name('alerts:reminders');
Schedule::job(new SendDigestsJob())->hourlyAt(0)->name('alerts:digests');
