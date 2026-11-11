<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('redireciona visitantes para o login', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('renderiza a página de login', function () {
    $this->get('/login')->assertOk()->assertInertia(fn(Assert $page) => $page->component('Auth/Login'));
});

it('autentica com credenciais válidas', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('rejeita senha inválida', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'errada'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('cadastra usuário comum e provisiona perfil de filtro e preferências', function () {
    $this->seed(SettingsSeeder::class);

    $this->post('/register', [
        'name' => 'Fulano',
        'email' => 'fulano@example.com',
        'password' => 'Senha-Muito-Forte-2026',
        'password_confirmation' => 'Senha-Muito-Forte-2026',
    ])->assertRedirect('/dashboard');

    $user = User::query()->where('email', 'fulano@example.com')->firstOrFail();
    expect($user->isAdmin())->toBeFalse()
        ->and($user->filterProfiles()->count())->toBe(1)
        // usuário comum não recebe a preferência "falha em fonte" (só admin)
        ->and($user->notificationPreferences()->where('notification_type', 'falha_fonte')->exists())->toBeFalse()
        ->and($user->notificationPreferences()->where('channel', 'webpush')->where('enabled', true)->exists())->toBeFalse();
});

it('mostra o dashboard para usuário autenticado', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('Dashboard')
            ->has('stats.novos_24h')
            ->where('auth.user.is_admin', false));
});

it('exige 2FA quando habilitado', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
});
