<?php

declare(strict_types=1);

use App\Application\Concursos\ConcursoClassifier;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\Orgao;
use App\Models\User;
use App\Models\UserConcurso;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([UfSeeder::class, SettingsSeeder::class]);
    $this->user = User::factory()->create();

    $make = function (string $orgao, string $uf, array $cargo, array $concurso = []): Concurso {
        $o = Orgao::factory()->create(['nome' => $orgao, 'uf' => $uf]);
        $c = Concurso::factory()->for($o)->create([
            'uf' => $uf, 'titulo' => "Concurso {$orgao}", 'search_text' => "{$orgao} {$cargo['nome']}",
            'status' => ConcursoStatus::InscricoesAbertas, ...$concurso,
        ]);
        Cargo::factory()->for($c)->create(['escolaridade' => Escolaridade::Superior, 'salario_estimado' => false, ...$cargo]);
        // Agregados (has_ti, salario_max...) como o pipeline real calcula
        app(ConcursoClassifier::class)->classify($c);
        $c->save();

        return $c;
    };

    $this->ti = $make('Prefeitura de Curitiba', 'PR', ['nome' => 'Analista de Sistemas', 'is_ti' => true, 'salario_base' => 700000, 'remuneracao_total' => 700000], ['inscricao_fim' => today()->addDays(2)]);
    $this->sc = $make('Câmara de Joinville', 'SC', ['nome' => 'Analista Administrativo', 'salario_base' => 500000, 'remuneracao_total' => 500000]);
    $this->baixo = $make('Prefeitura de Pelotas', 'RS', ['nome' => 'Auxiliar', 'salario_base' => 200000, 'remuneracao_total' => 200000]);
    $this->desconhecido = $make('Prefeitura de São Luís', 'MA', ['nome' => 'Fiscal de Tributos', 'salario_base' => null, 'remuneracao_total' => null]);
    $this->encerrado = $make('Prefeitura de Lages', 'SC', ['nome' => 'Médico', 'salario_base' => 1500000, 'remuneracao_total' => 1500000], ['status' => ConcursoStatus::Homologado]);
});

/** @return list<int> */
function listingIds(array $params = []): array
{
    $ids = [];
    test()->actingAs(test()->user)->get(route('concursos.index', $params))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = collect($page->toArray()['props']['concursos']['data'])->pluck('id')->all();
        });

    return $ids;
}

it('lista na aba padrão só os compatíveis em andamento, com TI primeiro', function () {
    expect(listingIds())->toBe([$this->ti->id, $this->sc->id]);
});

it('trata técnico em enfermagem como TI: aceito, destacado, primeiro na lista e no filtro de prioritários', function () {
    $o = Orgao::factory()->create(['nome' => 'Hospital Municipal de Chapecó', 'uf' => 'SC']);
    $enf = Concurso::factory()->for($o)->create([
        'uf' => 'SC', 'titulo' => 'Concurso Hospital', 'search_text' => 'hospital', 'status' => ConcursoStatus::InscricoesAbertas,
        'first_seen_at' => now()->subDays(10),
    ]);
    Cargo::factory()->for($enf)->create([
        'nome' => 'Técnico em Enfermagem', 'escolaridade' => Escolaridade::Tecnico,
        'salario_base' => 450000, 'remuneracao_total' => 450000, 'salario_estimado' => false,
    ]);
    app(ConcursoClassifier::class)->classify($enf);
    $enf->save();

    expect($enf->has_tec_enfermagem)->toBeTrue()
        ->and($enf->has_ti)->toBeFalse()
        ->and(listingIds())->toBe([$this->ti->id, $enf->id, $this->sc->id])
        ->and(listingIds(['prioritarios' => 1]))->toBe([$this->ti->id, $enf->id]);

    $this->actingAs($this->user)->get(route('concursos.index'))
        ->assertInertia(fn(Assert $page) => $page
            ->where('concursos.data.1.has_tec_enfermagem', true)
            ->where('concursos.data.1.cargos_destaque.0.is_tec_enfermagem', true));
});

it('separa os de salário desconhecido em outra aba e conta as abas', function () {
    expect(listingIds(['tab' => 'desconhecido']))->toBe([$this->desconhecido->id]);

    $this->actingAs($this->user)->get(route('concursos.index'))
        ->assertInertia(fn(Assert $page) => $page
            ->where('counts.padrao', 2)
            ->where('counts.desconhecido', 1)
            ->where('counts.todos', 4)); // homologado fica de fora por padrão
});

it('filtra por UF, TI, salário, prazo e busca textual', function () {
    expect(listingIds(['uf' => ['SC']]))->toBe([$this->sc->id])
        ->and(listingIds(['prioritarios' => 1]))->toBe([$this->ti->id])
        ->and(listingIds(['salario_min' => 6000]))->toBe([$this->ti->id])
        ->and(listingIds(['prazo' => 3]))->toBe([$this->ti->id])
        ->and(listingIds(['q' => 'joinville']))->toBe([$this->sc->id])
        ->and(listingIds(['tab' => 'todos', 'status' => ['todos'], 'q' => 'lages']))->toBe([$this->encerrado->id]);
});

it('ordena por salário e por prazo', function () {
    expect(listingIds(['tab' => 'todos', 'ordem' => 'salario']))->toBe([$this->ti->id, $this->sc->id, $this->baixo->id, $this->desconhecido->id])
        ->and(listingIds(['ordem' => 'prazo'])[0])->toBe($this->ti->id);
});

it('mostra favoritos e esconde descartados', function () {
    UserConcurso::query()->create(['user_id' => $this->user->id, 'concurso_id' => $this->sc->id, 'favorito' => true]);
    UserConcurso::query()->create(['user_id' => $this->user->id, 'concurso_id' => $this->ti->id, 'favorito' => false, 'status_pessoal' => 'descartado']);

    expect(listingIds(['favoritos' => 1]))->toBe([$this->sc->id])
        ->and(listingIds())->toBe([$this->sc->id])
        ->and(listingIds(['mostrar_descartados' => 1]))->toBe([$this->ti->id, $this->sc->id]);
});

it('rejeita filtros inválidos', function () {
    $this->actingAs($this->user)->get(route('concursos.index', ['uf' => ['XYZ'], 'ordem' => 'drop table']))
        ->assertSessionHasErrors(['uf.0', 'ordem']);
});

it('pagina no servidor mantendo os filtros na URL', function () {
    foreach (range(1, 25) as $i) {
        $o = Orgao::factory()->create(['uf' => 'PR']);
        $c = Concurso::factory()->for($o)->create(['uf' => 'PR', 'status' => ConcursoStatus::InscricoesAbertas]);
        Cargo::factory()->for($c)->create([
            'escolaridade' => Escolaridade::Superior, 'formacao' => Formacao::QualquerArea,
            'salario_base' => 500000, 'remuneracao_total' => 500000,
        ]);
    }

    $this->actingAs($this->user)->get(route('concursos.index', ['uf' => ['PR'], 'page' => 2]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('concursos.current_page', 2)
            ->where('concursos.total', 26)
            ->has('concursos.data', 6)
            ->where('filters.uf', ['PR']));
});

it('mostra o detalhe com o resultado do filtro por cargo', function () {
    Cargo::factory()->for($this->sc)->create(['nome' => 'Servente', 'escolaridade' => Escolaridade::Fundamental, 'salario_base' => 150000]);

    $this->actingAs($this->user)->get(route('concursos.show', $this->sc))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('Concursos/Show')
            ->where('concurso.cargos.0.nome', 'Analista Administrativo')
            ->where('concurso.cargos.0.filtro', 'match')
            ->where('concurso.cargos.1.filtro', 'no_match')
            ->has('statusPessoalOptions', 3));
});

it('salva favorito, status pessoal e anotações', function () {
    $this->actingAs($this->user)->patch(route('concursos.tracking', $this->sc), ['status_pessoal' => 'inscrito'])->assertRedirect();
    $this->actingAs($this->user)->patch(route('concursos.tracking', $this->sc), ['anotacoes' => 'Levar documento'])->assertRedirect();

    $t = UserConcurso::query()->where('user_id', $this->user->id)->where('concurso_id', $this->sc->id)->firstOrFail();
    expect($t->favorito)->toBeTrue() // inscrito implica acompanhar
        ->and($t->status_pessoal?->value)->toBe('inscrito')
        ->and($t->anotacoes)->toBe('Levar documento');

    $this->actingAs($this->user)->patch(route('concursos.tracking', $this->sc), ['status_pessoal' => 'invalido'])
        ->assertSessionHasErrors('status_pessoal');
});

it('mostra o início com números e prazos da semana', function () {
    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn(Assert $page) => $page
            ->component('Dashboard')
            ->where('stats.prazos_semana', 1)
            ->where('stats.a_confirmar', 1)
            ->has('prazos', 1)
            ->where('prazos.0.id', $this->ti->id));
});

it('conta como novos só os descobertos nas últimas 24h e 7 dias', function () {
    $this->sc->forceFill(['first_seen_at' => now()->subDays(3)])->save();

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn(Assert $page) => $page
            ->where('stats.novos_24h', 1)
            ->where('stats.novos_7d', 2)
            ->has('porUf', 5)
            ->where('porUf.4.uf', 'BR'));
});
