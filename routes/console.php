<?php

declare(strict_types=1);

use App\Application\Collection\CheckSourceHealth;
use App\Application\Concursos\ReclassifyConcursos;
use App\Application\Concursos\StatusRefresher;
use App\Application\Documents\ProcessDocument;
use App\Application\Documents\ProcessPendingDocuments;
use App\Application\Notifications\DispatchConcursoEvents;
use App\Application\Notifications\FlushDeferredAlerts;
use App\Application\Notifications\SendDailyDigests;
use App\Application\Notifications\SendScheduledReminders;
use App\Jobs\DispatchAlertsJob;
use App\Jobs\ProcessDocumentsJob;
use App\Jobs\SendDigestsJob;
use App\Jobs\SendRemindersJob;
use App\Models\Concurso;
use App\Models\ConcursoVersion;
use App\Models\Document;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('documents:process {--id= : processa só este documento (força o download)} {--limit=20}', function (ProcessPendingDocuments $pending, ProcessDocument $one) {
    if ($this->option('id') !== null) {
        $doc = Document::query()->findOrFail((int) $this->option('id'));
        $this->info('Resultado: ' . $one($doc, force: true) . ($doc->error ? " ({$doc->error})" : ''));

        return;
    }
    $counts = $pending((int) $this->option('limit'));
    $this->info($counts === null ? 'Outro processo já está processando documentos.' : (json_encode($counts) ?: '{}'));
})->purpose('Baixa e lê editais/retificações pendentes (PDF)');

Artisan::command('documents:recheck {--days=7}', function (ProcessPendingDocuments $pending) {
    $this->info($pending->recheck((int) $this->option('days')) . ' documento(s) de concursos ativos voltaram para a fila.');
})->purpose('Reverifica editais de concursos ativos (detecta documentos substituídos)');

Artisan::command('sources:health', function (CheckSourceHealth $check) {
    $stale = $check();
    $this->info($stale === [] ? 'Todas as fontes ativas tiveram sucesso recente.' : 'Sem sucesso recente: ' . implode(', ', $stale));
})->purpose('Avisa os admins sobre fontes ativas sem sucesso há mais de N horas');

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
// O ping de monitoramento (HEALTHCHECK_PING_URL) vai junto da rodada principal: sem ping = agendador parado.
$heartbeat = (string) config('radar.monitoring.heartbeat_url');
Schedule::command('sources:dispatch-due')->everyTenMinutes()->withoutOverlapping()
    ->pingOnSuccessIf($heartbeat !== '', $heartbeat);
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

// Editais (PDF): pendentes a cada 15 min; reverificação semanal dos concursos ativos.
Schedule::job(new ProcessDocumentsJob())->everyFifteenMinutes()->name('documents:process');
Schedule::command('documents:recheck')->weeklyOn(1, '04:00');

// Saúde das fontes: sem sucesso há mais de N horas → admin.
Schedule::command('sources:health')->hourlyAt(20);
