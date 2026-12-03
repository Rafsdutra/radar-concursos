<?php

declare(strict_types=1);

use App\Application\Concursos\ConcursoClassifier;
use App\Application\Contracts\AlertSender;
use App\Application\Notifications\AlertSourceFailure;
use App\Application\Notifications\DispatchConcursoEvents;
use App\Application\Notifications\FlushDeferredAlerts;
use App\Application\Notifications\SendDailyDigests;
use App\Application\Notifications\SendScheduledReminders;
use App\Application\Users\ProvisionUserDefaults;
use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DeliveryStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\NotificationChannel;
use App\Domain\Enums\NotificationType;
use App\Domain\Enums\SourceRunStatus;
use App\Domain\Enums\StatusPessoal;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\Orgao;
use App\Models\Source;
use App\Models\SourceRun;
use App\Models\User;
use App\Models\UserConcurso;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;
use Tests\Support\FakeAlertSender;

beforeEach(function () {
    $this->seed([UfSeeder::class, SettingsSeeder::class]);
    $this->sender = new FakeAlertSender();
    $this->app->instance(AlertSender::class, $this->sender);

    $this->user = User::factory()->create();
    app(ProvisionUserDefaults::class)($this->user);
    $this->user->refresh();
});

function alertConcurso(array $cargo = [], array $concurso = []): Concurso
{
    $o = Orgao::query()->where('nome', 'Prefeitura de Curitiba')->first()
        ?? Orgao::factory()->create(['nome' => 'Prefeitura de Curitiba', 'uf' => 'PR']);
    $c = Concurso::factory()->for($o)->create(['uf' => 'PR', 'status' => ConcursoStatus::InscricoesAbertas, ...$concurso]);
    Cargo::factory()->for($c)->create([
        'nome' => 'Analista de Sistemas', 'escolaridade' => Escolaridade::Superior,
        'salario_base' => 700000, 'remuneracao_total' => 700000, 'salario_estimado' => false, ...$cargo,
    ]);
    app(ConcursoClassifier::class)->classify($c);
    $c->save();

    return $c->fresh();
}

function alertEvent(Concurso $c, ConcursoEventType $type, array $payload = [], ?DateTimeInterface $at = null): ConcursoEvent
{
    return ConcursoEvent::query()->create([
        'concurso_id' => $c->id, 'type' => $type, 'payload' => $payload, 'occurred_at' => $at ?? now(),
    ]);
}

function dispatchAlerts(): ?array
{
    return app(DispatchConcursoEvents::class)();
}

it('alerta concurso novo compatível: sininho na hora, e-mail no resumo e push só com dispositivo', function () {
    $c = alertConcurso();
    $e = alertEvent($c, ConcursoEventType::Descoberto);

    expect(dispatchAlerts())->toBe(['events' => 1, 'alerts' => 1])
        ->and($this->sender->sentTo($this->user))->toBe(['novo_concurso@database']);

    $msg = $this->sender->sent[0]['message'];
    expect($msg->title)->toBe('Novo concurso (TI): Prefeitura de Curitiba')
        ->and($msg->body)->toContain('Analista de Sistemas')->toContain('R$ 7.000,00')
        ->and($msg->prioritario)->toBeTrue()
        ->and($msg->path)->toBe("/concursos/{$c->id}");

    $statuses = NotificationDelivery::query()->where('user_id', $this->user->id)->pluck('status', 'channel')->map->value->all();
    expect($statuses)->toBe(['database' => 'sent', 'mail' => 'queued_digest'])
        ->and($e->fresh()->dispatched_at)->not->toBeNull();
});

it('diz em que pé está o concurso que o radar descobre por notícia de outra etapa', function (ConcursoStatus $status, string $title) {
    // "Concurso Brusque SC: resultado final disponível!": o concurso é novo para o radar, não é uma abertura.
    $c = alertConcurso([], ['status' => $status, 'titulo' => 'Concurso Brusque SC: resultado final disponível!']);
    alertEvent($c, ConcursoEventType::Descoberto, ['titulo' => 'Concurso Brusque SC: resultado final disponível!']);

    dispatchAlerts();

    $msg = $this->sender->sent[0]['message'];
    expect($msg->title)->toBe($title)
        ->and($msg->body)->toStartWith('Concurso Brusque SC: resultado final disponível!');
})->with([
    'resultado' => [ConcursoStatus::ProvasRealizadas, 'Concurso em andamento (TI): Prefeitura de Curitiba'],
    'prova marcada' => [ConcursoStatus::InscricoesEncerradas, 'Concurso com inscrições encerradas (TI): Prefeitura de Curitiba'],
    'previsto' => [ConcursoStatus::Previsto, 'Concurso previsto (TI): Prefeitura de Curitiba'],
    'aberto' => [ConcursoStatus::InscricoesAbertas, 'Novo concurso (TI): Prefeitura de Curitiba'],
]);

it('nunca entrega o mesmo evento duas vezes no mesmo canal', function () {
    $c = alertConcurso();
    $e = alertEvent($c, ConcursoEventType::Descoberto);
    dispatchAlerts();

    // Reprocessar (ex.: job repetido) não reenvia.
    $e->forceFill(['dispatched_at' => null])->save();
    dispatchAlerts();

    expect($this->sender->sentTo($this->user))->toBe(['novo_concurso@database'])
        ->and(NotificationDelivery::query()->count())->toBe(2);
});

it('não alerta quem não tem perfil compatível, quem desligou o alerta do perfil nem quem descartou', function () {
    $c = alertConcurso(['salario_base' => 200000, 'remuneracao_total' => 200000]); // abaixo do mínimo
    alertEvent($c, ConcursoEventType::Descoberto);
    dispatchAlerts();
    expect($this->sender->sent)->toBe([]);

    $c2 = alertConcurso();
    UserConcurso::query()->create(['user_id' => $this->user->id, 'concurso_id' => $c2->id, 'status_pessoal' => StatusPessoal::Descartado]);
    alertEvent($c2, ConcursoEventType::Descoberto);
    dispatchAlerts();
    expect($this->sender->sent)->toBe([]);

    $this->user->filterProfiles()->update(['notify' => false]);
    alertEvent(alertConcurso(), ConcursoEventType::Descoberto);
    dispatchAlerts();
    expect($this->sender->sent)->toBe([]);
});

it('avisa concurso "a confirmar" para quem inclui a confirmar no perfil, dizendo o que falta', function () {
    // Concurso Unificado do MA: a notícia chega antes do edital, só com o teto da faixa salarial.
    $c = alertConcurso(
        ['nome' => 'Vários cargos', 'salario_base' => null, 'remuneracao_total' => null, 'salario_min' => 163176,
            'salario_max' => 1495078, 'salario_estimado' => true, 'salario_desconhecido' => false],
        ['titulo' => 'Concurso Unificado abre mais de 2,3 mil vagas', 'salario_faixa_min' => 163176, 'salario_faixa_max' => 1495078],
    );
    expect($c->has_a_confirmar)->toBeTrue()->and($c->matches_filter)->toBeFalse();
    alertEvent($c, ConcursoEventType::Descoberto);

    dispatchAlerts();

    $msg = $this->sender->sent[0]['message'];
    expect($this->sender->sentTo($this->user))->toBe(['novo_concurso@database'])
        ->and($msg->title)->toBe('Novo concurso (a confirmar): Prefeitura de Curitiba')
        ->and($msg->body)->toContain('Concurso Unificado')->toContain('ainda não confirmados')->toContain('R$ 14.950,78')
        ->and($msg->prioritario)->toBeFalse();
});

it('não avisa "a confirmar" para quem desligou a opção, nem quando o teto fica abaixo do mínimo', function () {
    $semSalario = ['nome' => 'Vários cargos', 'salario_base' => null, 'remuneracao_total' => null, 'salario_estimado' => true,
        'salario_desconhecido' => false, 'salario_min' => 150000];

    $profile = $this->user->filterProfiles()->firstOrFail();
    $profile->update(['criteria' => [...$profile->filter_criteria->toArray(), 'incluir_a_confirmar' => false]]);
    alertEvent(alertConcurso([...$semSalario, 'salario_max' => 1495078]), ConcursoEventType::Descoberto);
    dispatchAlerts();
    expect($this->sender->sent)->toBe([]);

    $profile->update(['criteria' => [...$profile->filter_criteria->toArray(), 'incluir_a_confirmar' => true]]);
    alertEvent(alertConcurso([...$semSalario, 'salario_max' => 250000]), ConcursoEventType::Descoberto); // teto abaixo do mínimo
    dispatchAlerts();
    expect($this->sender->sent)->toBe([]);
});

it('não avisa "a confirmar" sem nenhum salário conhecido: notícia vaga fica só na listagem', function () {
    // Concurso Bacen: "banca definida; edital até 30 de dezembro" — nenhum valor de salário.
    $c = alertConcurso(['nome' => 'Analista', 'salario_base' => null, 'remuneracao_total' => null, 'salario_min' => null,
        'salario_max' => null, 'salario_estimado' => false, 'salario_desconhecido' => true]);
    expect($c->has_a_confirmar)->toBeTrue();
    alertEvent($c, ConcursoEventType::Descoberto);

    dispatchAlerts();

    expect($this->sender->sent)->toBe([]);
});

it('avisa alteração relevante só em concurso favoritado', function () {
    $c = alertConcurso();
    alertEvent($c, ConcursoEventType::DatasInscricaoAlteradas, ['de' => ['fim' => '2026-11-20'], 'para' => ['fim' => '2026-11-30']]);
    dispatchAlerts();
    expect($this->sender->sent)->toBe([]);

    UserConcurso::query()->create(['user_id' => $this->user->id, 'concurso_id' => $c->id, 'favorito' => true]);
    alertEvent($c, ConcursoEventType::DatasInscricaoAlteradas, ['de' => ['fim' => '2026-11-20'], 'para' => ['fim' => '2026-11-30']]);
    dispatchAlerts();

    // Alteração em favorito: e-mail na hora (padrão), além do sininho.
    expect($this->sender->sentTo($this->user))->toBe(['alteracao_favorito@database', 'alteracao_favorito@mail'])
        ->and($this->sender->sent[0]['message']->body)->toContain('fim das inscrições: 20/11/2026 → 30/11/2026');
});

it('manda um alerta só por concurso quando vários eventos chegam juntos', function () {
    $c = alertConcurso();
    alertEvent($c, ConcursoEventType::Descoberto);
    alertEvent($c, ConcursoEventType::InscricoesAbertas);
    dispatchAlerts();

    expect($this->sender->sentTo($this->user))->toBe(['novo_concurso@database']);
});

it('ignora eventos antigos, mas os marca como despachados', function () {
    $e = alertEvent(alertConcurso(), ConcursoEventType::Descoberto, at: now()->subDays(5));
    dispatchAlerts();

    expect($this->sender->sent)->toBe([])
        ->and($e->fresh()->dispatched_at)->not->toBeNull();
});

it('adia o push no horário de silêncio e envia quando ele acaba', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 23:30', 'America/Sao_Paulo'));
    $this->user->forceFill(['quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00'])->save();
    NotificationPreference::query()->where('user_id', $this->user->id)->where('channel', 'webpush')->update(['enabled' => true]);
    $this->sender->pushTargets[$this->user->id] = true;

    alertEvent(alertConcurso(), ConcursoEventType::Descoberto);
    dispatchAlerts();

    $push = NotificationDelivery::query()->where('channel', 'webpush')->firstOrFail();
    expect($this->sender->sentTo($this->user))->toBe(['novo_concurso@database'])
        ->and($push->status)->toBe(DeliveryStatus::Deferred)
        ->and($push->available_at?->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-11-12 07:00');

    $this->travelTo(CarbonImmutable::parse('2026-11-12 06:59', 'America/Sao_Paulo'));
    expect(app(FlushDeferredAlerts::class)())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-11-12 07:05', 'America/Sao_Paulo'));
    expect(app(FlushDeferredAlerts::class)())->toBe(1)
        ->and($this->sender->sentTo($this->user))->toBe(['novo_concurso@database', 'novo_concurso@webpush'])
        ->and($push->fresh()->status)->toBe(DeliveryStatus::Sent);
});

it('registra a falha de um canal sem impedir os outros', function () {
    NotificationPreference::query()->where('user_id', $this->user->id)
        ->where('notification_type', 'novo_concurso')->where('channel', 'mail')->update(['frequency' => 'imediato']);
    $this->sender->failing = ['mail'];

    alertEvent(alertConcurso(), ConcursoEventType::Descoberto);
    dispatchAlerts();

    $mail = NotificationDelivery::query()->where('channel', 'mail')->firstOrFail();
    expect($this->sender->sentTo($this->user))->toBe(['novo_concurso@database'])
        ->and($mail->status)->toBe(DeliveryStatus::Failed)
        ->and($mail->error)->toContain('Falha simulada');
});

it('envia o resumo diário no horário do usuário, com os prioritários primeiro', function () {
    alertEvent(alertConcurso(['nome' => 'Agente Administrativo', 'escolaridade' => Escolaridade::Medio]), ConcursoEventType::Descoberto);
    alertEvent(alertConcurso(), ConcursoEventType::Descoberto);
    dispatchAlerts();

    $this->travelTo(CarbonImmutable::parse('2026-11-12 06:00', 'America/Sao_Paulo'));
    expect(app(SendDailyDigests::class)())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-11-12 07:00', 'America/Sao_Paulo'));
    expect(app(SendDailyDigests::class)())->toBe(1)
        ->and($this->sender->digests)->toHaveCount(1)
        ->and($this->sender->digests[0]['messages'][0]->prioritario)->toBeTrue()
        ->and(NotificationDelivery::query()->where('status', 'queued_digest')->count())->toBe(0);

    // Nada novo: não manda resumo vazio.
    expect(app(SendDailyDigests::class)(force: true))->toBe(0);
});

it('monta o resumo com o concurso como está agora, não como estava no alerta', function () {
    $c = alertConcurso([], ['titulo' => 'Processo seletivo — Governo do Estado do Maranhão', 'inscricao_fim' => null]);
    alertEvent($c, ConcursoEventType::Descoberto, ['titulo' => 'Processo seletivo — Governo do Estado do Maranhão']);
    dispatchAlerts();

    // Corrigido depois do alerta e antes do resumo: órgão, título e prazo.
    $c->orgao_id = Orgao::factory()->create(['nome' => 'Universidade Estadual da Região Tocantina do Maranhão', 'uf' => 'MA'])->id;
    $c->titulo = 'Processo seletivo — Universidade Estadual da Região Tocantina do Maranhão';
    $c->inscricao_fim = CarbonImmutable::parse('2026-12-20');
    $c->save();

    expect(app(SendDailyDigests::class)(force: true))->toBe(1);
    $m = $this->sender->digests[0]['messages'][0];
    expect($m->title)->toContain('Universidade Estadual da Região Tocantina do Maranhão')
        ->and($m->body)->toContain('Processo seletivo — Universidade Estadual')
        ->and($m->body)->toContain('inscrições até 20/12/2026')
        ->and($m->body)->not->toContain('Governo do Estado');
});

it('lembra o prazo de favoritos e a prova de quem está inscrito, uma vez por dia', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 08:00', 'America/Sao_Paulo'));
    $prazo = alertConcurso(concurso: ['inscricao_fim' => '2026-11-14']);
    $prova = alertConcurso(concurso: ['inscricao_fim' => '2026-11-01', 'data_prova' => '2026-11-12']);
    $longe = alertConcurso(concurso: ['inscricao_fim' => '2026-11-20']);
    UserConcurso::query()->create(['user_id' => $this->user->id, 'concurso_id' => $prazo->id, 'favorito' => true]);
    UserConcurso::query()->create(['user_id' => $this->user->id, 'concurso_id' => $prova->id, 'status_pessoal' => StatusPessoal::Inscrito]);
    UserConcurso::query()->create(['user_id' => $this->user->id, 'concurso_id' => $longe->id, 'favorito' => true]);

    expect(app(SendScheduledReminders::class)())->toBe(2);
    app(SendScheduledReminders::class)();

    $titles = array_values(array_unique(array_map(fn(array $s) => $s['message']->title, $this->sender->sent)));
    expect($this->sender->sentTo($this->user))->toBe([
        'prazo_inscricao@database', 'prazo_inscricao@mail', 'prova_proxima@database', 'prova_proxima@mail',
    ])->and($titles)->toBe(['Inscrições terminam em 3 dias: Prefeitura de Curitiba', 'Prova é amanhã: Prefeitura de Curitiba']);
});

it('avisa os admins na primeira falha de uma fonte, não nas seguintes', function () {
    $admin = User::factory()->admin()->create();
    app(ProvisionUserDefaults::class)($admin);
    $source = Source::factory()->create(['nome' => 'PCI', 'consecutive_failures' => 1, 'last_error' => 'HTTP 500']);
    $failedRun = fn() => SourceRun::query()->create([
        'source_id' => $source->id, 'trigger' => 'schedule', 'status' => SourceRunStatus::Failed, 'started_at' => now(),
        'errors' => [], 'items_read' => 0, 'items_new' => 0, 'items_updated' => 0, 'items_skipped' => 0, 'errors_count' => 1,
    ]);

    app(AlertSourceFailure::class)($source, $failedRun());
    $source->consecutive_failures = 2;
    app(AlertSourceFailure::class)($source, $failedRun());

    expect($this->sender->sentTo($admin))->toBe(['falha_fonte@database', 'falha_fonte@mail'])
        ->and($this->sender->sentTo($this->user))->toBe([])
        ->and($this->sender->sent[0]['message']->title)->toBe('Fonte com falha: PCI');
});

it('o primeiro dispositivo liga o push para os tipos que o usuário já recebe no app', function () {
    expect(NotificationPreference::query()->where('user_id', $this->user->id)->where('channel', 'webpush')->where('enabled', true)->count())->toBe(0);

    $this->actingAs($this->user)->postJson(route('push.subscribe'), [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
        'keys' => ['p256dh' => 'BKey', 'auth' => 'authToken'],
        'content_encoding' => 'aes128gcm',
    ])->assertOk();

    $enabled = NotificationPreference::query()->where('user_id', $this->user->id)->where('channel', 'webpush')->where('enabled', true)
        ->pluck('notification_type')->map->value->sort()->values()->all();
    expect($this->user->pushSubscriptions()->count())->toBe(1)
        ->and($enabled)->toContain(NotificationType::NovoConcurso->value)
        ->and($enabled)->not->toContain(NotificationType::FalhaFonte->value);

    $this->actingAs($this->user)->deleteJson(route('push.unsubscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])->assertOk();
    expect($this->user->pushSubscriptions()->count())->toBe(0);
});

it('rejeita o push de teste sem dispositivo', function () {
    $this->actingAs($this->user)->from(route('notifications.index'))->post(route('push.test'))
        ->assertRedirect(route('notifications.index'))
        ->assertSessionHas('error');
});

it('o canal padrão de entrega do teste é o push', function () {
    $this->sender->pushTargets[$this->user->id] = true;
    $this->actingAs($this->user)->post(route('push.test'))->assertSessionHas('success');

    expect($this->sender->sent[0]['channel'])->toBe(NotificationChannel::WebPush->value);
});
