<?php

declare(strict_types=1);

use App\Application\Notifications\AlertMessage;
use App\Application\Users\ProvisionUserDefaults;
use App\Domain\Enums\NotificationType;
use App\Infrastructure\Notifications\AlertNotification;
use App\Infrastructure\Notifications\DigestNotification;
use App\Infrastructure\Notifications\LaravelAlertSender;
use App\Models\NotificationPreference;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([UfSeeder::class, SettingsSeeder::class]);
    $this->user = User::factory()->create();
    app(ProvisionUserDefaults::class)($this->user);
});

function message(string $path = '/concursos/1'): AlertMessage
{
    return new AlertMessage(NotificationType::NovoConcurso, 'event:1', 'Novo concurso: Prefeitura', 'Analista · até R$ 7.000,00', $path, 1, 1, true);
}

it('grava no sininho e abre o alerta marcando como lido', function () {
    app(LaravelAlertSender::class)->send($this->user, message(), App\Domain\Enums\NotificationChannel::Database);

    $n = $this->user->notifications()->firstOrFail();
    expect($n->type)->toBe('novo_concurso')
        ->and($n->data['title'])->toBe('Novo concurso: Prefeitura');

    $this->actingAs($this->user)->get(route('notifications.index'))
        ->assertInertia(fn(Assert $page) => $page
            ->component('Notifications/Index')
            ->where('unreadNotifications', 1)
            ->where('notifications.data.0.title', 'Novo concurso: Prefeitura')
            ->where('notifications.data.0.read', false)
            ->has('settings.preferences', 6)); // sem "falha em fonte" para não-admin

    $this->actingAs($this->user)->get(route('notifications.open', $n->id))->assertRedirect('/concursos/1');
    expect($n->fresh()->read_at)->not->toBeNull();
});

it('não redireciona para fora do app nem abre notificação de outro usuário', function () {
    app(LaravelAlertSender::class)->send($this->user, message('//evil.example'), App\Domain\Enums\NotificationChannel::Database);
    $n = $this->user->notifications()->firstOrFail();

    $this->actingAs($this->user)->get(route('notifications.open', $n->id))->assertRedirect('/notificacoes');
    $this->actingAs(User::factory()->create())->get(route('notifications.open', $n->id))->assertNotFound();
});

it('marca todas como lidas', function () {
    $sender = app(LaravelAlertSender::class);
    $sender->send($this->user, message(), App\Domain\Enums\NotificationChannel::Database);
    $sender->send($this->user, message(), App\Domain\Enums\NotificationChannel::Database);

    $this->actingAs($this->user)->post(route('notifications.read-all'))->assertRedirect();
    expect($this->user->unreadNotifications()->count())->toBe(0);
});

it('envia e-mail e resumo pelos canais do Laravel', function () {
    Notification::fake();
    $sender = app(LaravelAlertSender::class);

    $sender->send($this->user, message(), App\Domain\Enums\NotificationChannel::Mail);
    $sender->sendDigest($this->user, [message(), message('/concursos/2')]);

    Notification::assertSentTo($this->user, AlertNotification::class, fn(AlertNotification $n, array $channels) => $channels === ['mail']
        && str_contains((string) $n->toMail($this->user)->actionUrl, '/concursos/1'));
    Notification::assertSentTo($this->user, DigestNotification::class, fn(DigestNotification $n) => count($n->messages) === 2
        && $n->toMail($this->user)->subject === 'EditalRadar: 2 novidades');
});

it('escreve o rodapé do e-mail em português', function () {
    app()->setLocale('pt_BR');
    $html = (string) (new DigestNotification([message()], 'https://radar.test'))->toMail($this->user)->render();

    expect($html)->toContain('Abrir o Radar" não funcionar, copie e cole o endereço abaixo no seu navegador:')
        ->and($html)->toContain('Atenciosamente,')
        ->and($html)->toContain('Todos os direitos reservados.')
        ->and($html)->not->toContain('having trouble');
});

it('salva as preferências por canal, silêncio, resumo e lembretes', function () {
    $prefs = [
        ['type' => 'novo_concurso', 'channel' => 'mail', 'enabled' => true, 'frequency' => 'imediato'],
        ['type' => 'novo_concurso', 'channel' => 'database', 'enabled' => false, 'frequency' => 'digest_diario'],
        ['type' => 'falha_fonte', 'channel' => 'mail', 'enabled' => true, 'frequency' => 'imediato'], // não-admin: ignorado
    ];

    $this->actingAs($this->user)->put(route('notifications.settings'), [
        'preferences' => $prefs,
        'quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00',
        'digest_time' => '06:30', 'reminder_days' => [1, 7, 3],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $get = fn(string $type, string $channel) => NotificationPreference::query()
        ->where('user_id', $this->user->id)->where('notification_type', $type)->where('channel', $channel)->first();
    $u = $this->user->fresh();

    expect($get('novo_concurso', 'mail')->frequency->value)->toBe('imediato')
        ->and($get('novo_concurso', 'database')->enabled)->toBeFalse()
        ->and($get('novo_concurso', 'database')->frequency->value)->toBe('imediato') // resumo só existe no e-mail
        ->and($get('falha_fonte', 'mail'))->toBeNull()
        ->and(substr((string) $u->quiet_hours_start, 0, 5))->toBe('22:00')
        ->and(substr((string) $u->digest_time, 0, 5))->toBe('06:30')
        ->and($u->reminderDays())->toBe([7, 3, 1]);
});

it('valida horários das preferências', function () {
    $this->actingAs($this->user)->put(route('notifications.settings'), [
        'preferences' => [], 'quiet_hours_start' => '25:00', 'digest_time' => 'x', 'reminder_days' => [],
    ])->assertSessionHasErrors(['preferences', 'quiet_hours_start', 'quiet_hours_end', 'digest_time']);
});
