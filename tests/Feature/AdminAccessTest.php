<?php

declare(strict_types=1);

use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

it('bloqueia usuário comum nas rotas de admin', function () {
    $this->actingAs(User::factory()->create())->get('/admin/sources')->assertForbidden();
});

it('permite admin listar fontes', function () {
    Source::factory()->create(['nome' => 'Fonte X']);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/sources')
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('Admin/Sources/Index')
            ->has('sources', 1)
            ->where('sources.0.nome', 'Fonte X')
            ->where('sources.0.implemented', false));
});

it('restringe o Horizon a administradores', function () {
    expect(Gate::forUser(User::factory()->create())->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(User::factory()->admin()->create())->allows('viewHorizon'))->toBeTrue();
});
