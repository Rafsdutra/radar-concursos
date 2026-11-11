<?php

declare(strict_types=1);

use App\Infrastructure\Sources\Adapters\Aggregators\PciConcursosAdapter;
use App\Jobs\RunSourceJob;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->source = makeSource(PciConcursosAdapter::class, ['slug' => 'pci']);
});

it('enfileira a coleta ao clicar em "rodar agora"', function () {
    Queue::fake();

    $this->actingAs($this->admin)->post(route('admin.sources.run', $this->source))->assertRedirect();

    Queue::assertPushedOn('scraping', RunSourceJob::class, fn(RunSourceJob $job) => $job->sourceId === $this->source->id && $job->trigger === 'manual');
});

it('ativa e desativa a fonte registrando o motivo', function () {
    $this->actingAs($this->admin)->patch(route('admin.sources.toggle', $this->source), ['ativa' => false])->assertRedirect();
    expect($this->source->fresh()->ativa)->toBeFalse()
        ->and($this->source->fresh()->disabled_reason)->toBe('Desativada pelo administrador');

    $this->actingAs($this->admin)->patch(route('admin.sources.toggle', $this->source), ['ativa' => true]);
    expect($this->source->fresh()->ativa)->toBeTrue()
        ->and($this->source->fresh()->disabled_reason)->toBeNull();
});

it('mostra as execuções da fonte', function () {
    $this->source->runs()->create(['status' => 'failed', 'started_at' => now(), 'errors' => [['message' => 'HTTP 500', 'url' => null, 'at' => now()->toIso8601String()]]]);

    $this->actingAs($this->admin)->get(route('admin.sources.show', $this->source))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('Admin/Sources/Show')
            ->has('runs', 1)
            ->where('runs.0.status', 'failed'));
});

it('bloqueia usuários comuns', function () {
    $this->actingAs(User::factory()->create())->post(route('admin.sources.run', $this->source))->assertForbidden();
});
