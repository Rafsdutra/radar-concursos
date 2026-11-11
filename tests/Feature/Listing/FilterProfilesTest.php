<?php

declare(strict_types=1);

use App\Jobs\ReclassifyConcursosJob;
use App\Models\FilterProfile;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\MunicipioSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([UfSeeder::class, SettingsSeeder::class]);
    $this->user = User::factory()->create();
});

function criteriaPayload(array $overrides = []): array
{
    return [
        'ufs' => ['PR', 'SC'],
        'escolaridades' => ['superior'],
        'esferas' => ['municipal', 'estadual', 'federal'],
        'salario_minimo' => 5500,
        'salario_campo' => 'remuneracao_total',
        'faixa_modo' => 'max',
        'incluir_a_confirmar' => true,
        'formacoes' => ['qualquer_area', 'ti', 'tecnico_enfermagem'],
        'formacoes_excecoes' => ['técnico em radiologia'],
        'apenas_prioritarios' => true,
        'municipios' => [],
        'palavras_chave' => ['analista'],
        ...$overrides,
    ];
}

it('cria perfil guardando o salário em centavos e o primeiro vira padrão', function () {
    $this->actingAs($this->user)->post(route('filter-profiles.store'), [
        'nome' => 'TI no Sul', 'notify' => true, 'is_default' => false, 'criteria' => criteriaPayload(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $p = FilterProfile::query()->where('user_id', $this->user->id)->firstOrFail();
    expect($p->is_default)->toBeTrue()
        ->and($p->filter_criteria->salarioMinimoCentavos)->toBe(550000)
        ->and($p->filter_criteria->apenasPrioritarios)->toBeTrue()
        ->and($p->filter_criteria->palavrasChave)->toBe(['analista']);
});

it('troca o perfil padrão e impede excluir o último', function () {
    $a = $this->user->filterProfiles()->create(['nome' => 'A', 'criteria' => Setting::interestCriteria()->toArray(), 'is_default' => true]);
    $b = $this->user->filterProfiles()->create(['nome' => 'B', 'criteria' => Setting::interestCriteria()->toArray(), 'is_default' => false]);

    $this->actingAs($this->user)->put(route('filter-profiles.update', $b), [
        'nome' => 'B', 'notify' => false, 'is_default' => true, 'criteria' => criteriaPayload(),
    ])->assertSessionHasNoErrors();

    expect($a->fresh()->is_default)->toBeFalse()->and($b->fresh()->is_default)->toBeTrue();

    $this->actingAs($this->user)->delete(route('filter-profiles.destroy', $b));
    expect($a->fresh()->is_default)->toBeTrue(); // padrão passa para o que sobrou

    $this->actingAs($this->user)->delete(route('filter-profiles.destroy', $a))->assertSessionHas('error');
    expect($a->fresh())->not->toBeNull();
});

it('valida os critérios', function () {
    $this->actingAs($this->user)->post(route('filter-profiles.store'), [
        'nome' => '', 'notify' => true, 'is_default' => false,
        'criteria' => criteriaPayload(['ufs' => [], 'escolaridades' => ['doutorado'], 'salario_minimo' => -1]),
    ])->assertSessionHasErrors(['nome', 'criteria.ufs', 'criteria.escolaridades.0', 'criteria.salario_minimo']);
});

it('não deixa mexer no perfil de outro usuário', function () {
    $other = User::factory()->create();
    $p = $other->filterProfiles()->create(['nome' => 'X', 'criteria' => Setting::interestCriteria()->toArray(), 'is_default' => true]);

    $this->actingAs($this->user)->put(route('filter-profiles.update', $p), [
        'nome' => 'hack', 'notify' => true, 'is_default' => true, 'criteria' => criteriaPayload(),
    ])->assertNotFound();
    $this->actingAs($this->user)->delete(route('filter-profiles.destroy', $p))->assertNotFound();
});

it('dá a prévia de quantos concursos casam', function () {
    $this->actingAs($this->user)->postJson(route('filter-profiles.preview'), ['criteria' => criteriaPayload()])
        ->assertOk()
        ->assertJsonStructure(['padrao', 'desconhecido']);
});

it('lista os perfis com contagens', function () {
    $this->user->filterProfiles()->create(['nome' => 'A', 'criteria' => Setting::interestCriteria()->toArray(), 'is_default' => true]);

    $this->actingAs($this->user)->get(route('filter-profiles.index'))
        ->assertInertia(fn(Assert $page) => $page
            ->component('FilterProfiles/Index')
            ->has('profiles', 1)
            ->where('profiles.0.criteria.salario_minimo', 4000)
            ->has('profiles.0.counts.padrao'));
});

it('admin edita os critérios globais e enfileira a reclassificação', function () {
    Queue::fake();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->put(route('admin.criteria.update'), ['criteria' => criteriaPayload(['salario_minimo' => 4500])])
        ->assertSessionHasNoErrors();

    expect(Setting::interestCriteria()->salarioMinimoCentavos)->toBe(450000);
    Queue::assertPushed(ReclassifyConcursosJob::class);

    $this->actingAs($this->user)->put(route('admin.criteria.update'), ['criteria' => criteriaPayload()])->assertForbidden();
});

it('busca municípios para o autocomplete', function () {
    $this->seed(MunicipioSeeder::class);

    $this->actingAs($this->user)->getJson(route('municipios.search', ['q' => 'sao jose dos p']))
        ->assertOk()
        ->assertJsonFragment(['nome' => 'São José dos Pinhais', 'uf' => 'PR']);
});
