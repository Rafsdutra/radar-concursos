<?php

declare(strict_types=1);

use App\Domain\Enums\ConcursoStatus;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoDuplicateDismissal;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedReferenceData();
    $this->admin = User::factory()->admin()->create();
    // A mesma notícia lida como concurso numa fonte e como processo seletivo em outra.
    $this->a = Concurso::factory()->create(['tipo' => 'concurso_publico', 'numero_edital' => '01/2026', 'inscricao_fim' => '2027-01-04', 'data_prova' => '2027-01-17']);
    $this->b = Concurso::factory()->create([
        'orgao_id' => $this->a->orgao_id, 'tipo' => 'processo_seletivo', 'numero_edital' => null,
        'inscricao_fim' => '2027-01-04', 'data_prova' => '2027-01-17',
    ]);
    // Mesmo órgão, edital diferente: não é par.
    Concurso::factory()->create(['orgao_id' => $this->a->orgao_id, 'numero_edital' => '02/2026', 'inscricao_fim' => '2027-02-01', 'data_prova' => '2027-03-07']);
    // Já homologado: fora do relatório.
    Concurso::factory()->create(['orgao_id' => $this->a->orgao_id, 'numero_edital' => null, 'status' => ConcursoStatus::Homologado, 'data_prova' => '2027-01-17']);
    Cargo::factory()->create(['concurso_id' => $this->a->id, 'nome' => 'Enfermeiro']);
    Cargo::factory()->create(['concurso_id' => $this->b->id, 'nome' => 'Enfermeiro']);
});

it('lista os pares suspeitos com os sinais', function () {
    $this->actingAs($this->admin)->get(route('admin.duplicates.index'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('Admin/Duplicates/Index')
            ->has('pairs', 1)
            ->where('pairs.0.a.id', $this->a->id)
            ->where('pairs.0.b.id', $this->b->id)
            ->where('pairs.0.mesmo_tipo', false)
            ->where('pairs.0.sinais', [['code' => 'prova', 'label' => 'Mesma data de prova'], ['code' => 'fim', 'label' => 'Mesmo fim de inscrições'], ['code' => 'cargos', 'label' => 'Cargos em comum']])
            ->where('pairs.0.cargos_em_comum', 1)
            ->has('tipos', 2));
});

it('junta o par com o tipo escolhido', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.duplicates.merge'), ['keep' => $this->a->id, 'absorb' => $this->b->id, 'tipo' => 'concurso_publico'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(Concurso::query()->find($this->b->id))->toBeNull()
        ->and($this->a->fresh()->tipo)->toBe('concurso_publico');
    $this->actingAs($this->admin)->get(route('admin.duplicates.index'))
        ->assertInertia(fn(Assert $page) => $page->has('pairs', 0));
});

it('"não são o mesmo" tira o par do relatório', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.duplicates.dismiss'), ['a' => $this->b->id, 'b' => $this->a->id])
        ->assertRedirect();

    expect(ConcursoDuplicateDismissal::query()->sole())
        ->concurso_a_id->toBe($this->a->id)
        ->concurso_b_id->toBe($this->b->id)
        ->dismissed_by->toBe($this->admin->id);
    $this->actingAs($this->admin)->get(route('admin.duplicates.index'))
        ->assertInertia(fn(Assert $page) => $page->has('pairs', 0));
});

it('valida o pedido e bloqueia usuários comuns', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.duplicates.merge'), ['keep' => $this->a->id, 'absorb' => $this->a->id, 'tipo' => 'estagio'])
        ->assertSessionHasErrors(['absorb', 'tipo']);

    $comum = User::factory()->create();
    $this->actingAs($comum)->get(route('admin.duplicates.index'))->assertForbidden();
    $this->actingAs($comum)->post(route('admin.duplicates.dismiss'), ['a' => $this->a->id, 'b' => $this->b->id])->assertForbidden();
});
