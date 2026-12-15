<?php

declare(strict_types=1);

use App\Application\Collection\CheckSourceHealth;
use App\Application\Concursos\MergeConcursos;
use App\Application\Concursos\MergeDuplicateCargos;
use App\Application\Concursos\PruneInvalidCargos;
use App\Application\Concursos\ReclassifyConcursos;
use App\Application\Concursos\ReviewCargoNames;
use App\Application\Concursos\StatusRefresher;
use App\Application\Documents\CollectLlmBatches;
use App\Application\Documents\ExtractWithLlm;
use App\Application\Documents\ProcessDocument;
use App\Application\Documents\ProcessPendingDocuments;
use App\Application\Documents\QueueLlmBackfill;
use App\Application\Documents\RecordLlmExtraction;
use App\Application\Documents\SubmitLlmBatch;
use App\Application\Evaluation\DraftExpected;
use App\Application\Evaluation\EvaluateExtraction;
use App\Application\Evaluation\EvaluationReport;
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
use App\Models\ExtractionSuggestion;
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

Artisan::command('llm:submit', function (SubmitLlmBatch $submit) {
    $r = $submit();
    $this->info(match ($r['status']) {
        'disabled' => 'Extração por IA desligada (LLM_EXTRACTION_ENABLED/chave no .env ou interruptor em Admin → Revisão).',
        'limit' => 'Limite diário de documentos atingido (LLM_DAILY_LIMIT).',
        'empty' => 'Nenhum edital na fila da IA.',
        'failed' => 'Falha ao enviar o lote (os documentos continuam na fila; veja o log).',
        default => "Lote {$r['batch']} enviado com {$r['submitted']} edital(is).",
    });
})->purpose('Envia os editais na fila da IA num lote (Message Batches, metade do preço)');

Artisan::command('llm:collect', function (CollectLlmBatches $collect) {
    $r = $collect();
    $this->info("{$r['batches']} lote(s): {$r['pending']} ainda em processamento, {$r['done']} edital(is) lido(s), {$r['failed']} com falha.");
})->purpose('Busca os lotes terminados e aplica o que não conflita com a leitura por regras');

Artisan::command('llm:backfill {--limit=100}', function (QueueLlmBackfill $backfill) {
    $this->info($backfill((int) $this->option('limit')) . ' edital(is) de concursos "a confirmar" entraram na fila da IA (saem no próximo llm:submit).');
})->purpose('Põe na fila da IA os editais já processados de concursos ativos que seguem "a confirmar"');

Artisan::command('llm:reapply {id? : id da sugestão, pendente ou aplicada (sem id: todas as pendentes)}', function (RecordLlmExtraction $record) {
    $query = ExtractionSuggestion::query()->orderBy('id');
    $this->argument('id') !== null
        ? $query->whereKey((int) $this->argument('id'))->whereIn('status', ['pending', 'applied'])
        : $query->where('status', 'pending');
    foreach ($query->get() as $s) {
        $s = $record->reapply($s);
        $this->info("Sugestão {$s->id}: {$s->status}" . ($s->conflicts ? ' (' . count($s->conflicts) . ' divergência(s))' : ''));
    }
})->purpose('Reconcilia de novo as sugestões pendentes com o resultado da IA já guardado (sem custo de API)');

Artisan::command('llm:eval {edital? : só este edital (pasta em tests/Fixtures/eval)} {--rascunho : gera esperado.rascunho.json para conferência} {--erros : lista exemplos de erro} {--markdown= : grava o relatório neste arquivo}', function (EvaluateExtraction $evaluate, DraftExpected $draft) {
    $only = $this->argument('edital');
    if ($this->option('rascunho')) {
        foreach ($draft($only) as $slug => $d) {
            $this->line("{$slug}: {$d['cargos']} cargo(s), {$d['conferir']} item(ns) a conferir → {$d['path']}");
        }

        return;
    }

    $report = $evaluate($only);
    if ($report->rows === []) {
        $this->warn('Nenhum edital com gabarito (esperado.json). Gere um rascunho com --rascunho e confira no edital.');

        return;
    }
    $readings = $report->readings();
    $this->table(['', ...array_map(EvaluationReport::label(...), $readings)], array_map(
        static fn(string $label, array $values) => [$label, ...array_map(static fn(string $r) => $values[$r] ?? '', $readings)],
        array_keys($report->table()),
        $report->table(),
    ));
    if ($this->option('erros')) {
        foreach ($report->totals() as $reading => $score) {
            $this->line("<comment>{$reading}</comment>");
            foreach (array_slice($score->misses, 0, 25) as $miss) {
                $this->line("  · {$miss}");
            }
        }
    }
    if (is_string($this->option('markdown'))) {
        file_put_contents($this->option('markdown'), $report->toMarkdown());
        $this->info('Relatório gravado em ' . $this->option('markdown'));
    }
})->purpose('Mede a leitura de editais (regras × IA × conciliado) contra o gabarito, sem chamar a API');

Artisan::command('documents:llm {id : id do documento}', function (ExtractWithLlm $extract) {
    $doc = Document::query()->findOrFail((int) $this->argument('id'));
    $this->info('Resultado: ' . $extract($doc));
})->purpose('Lê um edital com a IA na hora (preço cheio; o fluxo normal é o lote)');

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

Artisan::command('cargos:prune-invalid {--apply : remove de fato (sem ela, só lista)}', function (PruneInvalidCargos $prune) {
    $found = $prune((bool) $this->option('apply'));
    foreach ($found as $f) {
        $this->line("#{$f['concurso_id']}  {$f['nome']}");
    }
    $this->info(count($found) . ' cargo(s) inválido(s) ' . ($this->option('apply') ? 'removido(s).' : 'encontrado(s); rode com --apply para remover.'));
})->purpose('Tira dos concursos os "cargos" que não são cargos (taxa, título de seção, frase da notícia)');

Artisan::command('cargos:review-names {--limit=50 : concursos verificados nesta rodada} {--dry-run : só pergunta e lista, sem remover}', function (ReviewCargoNames $review) {
    $result = $review((int) $this->option('limit'), ! $this->option('dry-run'));
    foreach ($result['removed'] as $r) {
        $this->line("#{$r['concurso_id']}  {$r['nome']}");
    }
    $this->info(match ($result['status']) {
        'disabled' => 'IA desligada (Admin → Revisão) ou não configurada: nada verificado.',
        'limit' => 'Limite diário de verificações atingido.',
        'failed' => "Falha na API depois de {$result['checked']} concurso(s); o resto fica para a próxima rodada.",
        default => "{$result['checked']} concurso(s) verificado(s); " . count($result['removed']) . ' nome(s) ' . ($this->option('dry-run') ? 'seriam removidos (dry-run).' : 'removido(s).'),
    });
})->purpose('IA confere os nomes de cargo que as regras não confirmam e tira os que não são cargo');

Artisan::command('cargos:merge-duplicates {--apply : junta de fato (sem ela, só lista)}', function (MergeDuplicateCargos $merge) {
    $found = $merge((bool) $this->option('apply'));
    foreach ($found as $f) {
        $this->line("#{$f['concurso_id']}  " . implode(' = ', $f['nomes']));
    }
    $this->info(count($found) . ' cargo(s) duplicado(s) ' . ($this->option('apply') ? 'juntado(s).' : 'encontrado(s); rode com --apply para juntar.'));
})->purpose('Junta os cargos de um concurso escritos com e sem sigla (IA, TI, RH, TIC)');

Artisan::command('concursos:merge {keep : id do concurso que fica} {absorb : id do duplicado, que é apagado} {--force : não pede confirmação}', function (MergeConcursos $merge) {
    $show = function (string $label, int $id): void {
        $c = Concurso::query()->with('orgao')->withCount(['cargos', 'sources', 'documents'])->findOrFail($id);
        $this->line(sprintf(
            '%s #%d %s | %s | edital %s | fim %s | %d cargo(s), %d fonte(s), %d documento(s)',
            $label,
            $c->id,
            $c->orgao?->nome,
            $c->tipo,
            $c->numero_edital ?? '-',
            $c->inscricao_fim?->toDateString() ?? '-',
            $c->cargos_count,
            $c->sources_count,
            $c->documents_count,
        ));
    };
    $keep = (int) $this->argument('keep');
    $absorb = (int) $this->argument('absorb');
    $show('Fica:   ', $keep);
    $show('Absorve:', $absorb);
    if (! $this->option('force') && ! $this->confirm("Juntar #{$absorb} em #{$keep}? O #{$absorb} é apagado.")) {
        return;
    }
    $merged = $merge($keep, $absorb);
    $this->info("#{$absorb} juntado em #{$merged->id}.");
    $show('Ficou:  ', $merged->id);
})->purpose('Junta um concurso duplicado em outro (fontes, documentos, cargos, eventos e acompanhamento)');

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

// IA (se habilitada): editais com lacunas vão em lote a cada 5 horas (00:25, 05:25, 10:25, 15:25 e
// 20:25; o cron recomeça à meia-noite); os resultados são buscados a cada 10 min.
Schedule::command('llm:submit')->cron('25 */5 * * *')->withoutOverlapping();
Schedule::command('llm:collect')->everyTenMinutes()->withoutOverlapping();
// Nomes de cargo em dúvida (o que as regras não confirmam): a cada hora, só listas novas ou alteradas.
Schedule::command('cargos:review-names')->hourlyAt(40)->withoutOverlapping();

// Saúde das fontes: sem sucesso há mais de N horas → admin.
Schedule::command('sources:health')->hourlyAt(20);
