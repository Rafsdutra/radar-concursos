<?php

declare(strict_types=1);

use App\Application\Concursos\MergeConcursos;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\DataAuthority;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\Document;
use App\Models\User;
use App\Models\UserConcurso;

beforeEach(function () {
    seedReferenceData();
    $this->source = makeSource('App\\Infrastructure\\Sources\\Adapters\\Aggregators\\PciConcursosAdapter', ['slug' => 'pci']);
    $this->banca = makeSource('App\\Infrastructure\\Sources\\Adapters\\Bancas\\ObjetivaAdapter', ['slug' => 'objetiva', 'tipo' => 'banca']);

    // Agregador: notícia sem edital, com um cargo e um prazo errado.
    $this->keep = Concurso::factory()->create(['tipo' => 'concurso_publico', 'numero_edital' => null, 'inscricao_fim' => '2026-11-20', 'url_edital' => null]);
    // Banca: lido do edital (autoridade maior no prazo).
    $this->absorb = Concurso::factory()->create([
        'orgao_id' => $this->keep->orgao_id, 'tipo' => 'concurso_publico',
        'numero_edital' => '01/2026', 'inscricao_fim' => '2026-11-23', 'url_edital' => 'https://banca.test/edital.pdf',
        'field_authority' => ['inscricao_fim' => DataAuthority::Edital->value, 'numero_edital' => DataAuthority::Edital->value],
    ]);
    $this->keep->sources()->attach($this->source->id, ['url' => 'https://pci.test/x', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $this->absorb->sources()->attach($this->banca->id, ['url' => 'https://banca.test/2622', 'first_seen_at' => now(), 'last_seen_at' => now()]);
});

it('junta fontes, documentos, cargos e eventos no concurso que fica, respeitando a autoridade', function () {
    Cargo::factory()->create(['concurso_id' => $this->keep->id, 'nome' => 'Contador']);
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Contador']);
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Enfermeiro']);
    Document::query()->create(['concurso_id' => $this->absorb->id, 'url' => 'https://banca.test/edital.pdf', 'tipo' => 'edital']);
    ConcursoEvent::query()->create(['concurso_id' => $this->absorb->id, 'type' => ConcursoEventType::Descoberto, 'payload' => [], 'occurred_at' => now(), 'dispatched_at' => now()]);
    $eventsBefore = ConcursoEvent::query()->count();

    $merged = app(MergeConcursos::class)($this->keep->id, $this->absorb->id);

    expect(Concurso::query()->find($this->absorb->id))->toBeNull()
        ->and($merged->sources()->pluck('slug')->sort()->values()->all())->toBe(['objetiva', 'pci'])
        ->and($merged->documents()->count())->toBe(1)
        ->and($merged->cargos()->pluck('nome')->sort()->values()->all())->toBe(['Contador', 'Enfermeiro'])
        ->and($merged->numero_edital)->toBe('01/2026')
        ->and($merged->inscricao_fim->toDateString())->toBe('2026-11-23')
        ->and($merged->url_edital)->toBe('https://banca.test/edital.pdf')
        ->and($merged->field_authority['inscricao_fim'])->toBe(DataAuthority::Edital->value)
        // Nenhum evento novo (nada de alerta por causa da fusão); o do duplicado foi movido.
        ->and(ConcursoEvent::query()->count())->toBe($eventsBefore)
        ->and(ConcursoEvent::query()->where('concurso_id', $merged->id)->count())->toBe(1);
});

it('não troca um campo de autoridade maior pelo do duplicado', function () {
    $this->keep->update(['inscricao_fim' => '2026-11-30', 'field_authority' => ['inscricao_fim' => DataAuthority::Manual->value]]);

    $merged = app(MergeConcursos::class)($this->keep->id, $this->absorb->id);

    expect($merged->inscricao_fim->toDateString())->toBe('2026-11-30')
        ->and($merged->field_authority['inscricao_fim'])->toBe(DataAuthority::Manual->value);
});

it('troca o cargo genérico pelos cargos de verdade do duplicado', function () {
    Cargo::factory()->create(['concurso_id' => $this->keep->id, 'nome' => 'Vários cargos']);
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Enfermeiro']);

    $merged = app(MergeConcursos::class)($this->keep->id, $this->absorb->id);

    expect($merged->cargos()->pluck('nome')->all())->toBe(['Enfermeiro']);
});

it('com cargo genérico dos dois lados, fica um cargo genérico', function () {
    Cargo::factory()->create(['concurso_id' => $this->keep->id, 'nome' => 'Vários cargos']);
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Vários cargos']);

    $merged = app(MergeConcursos::class)($this->keep->id, $this->absorb->id);

    expect($merged->cargos()->pluck('nome')->all())->toBe(['Vários cargos']);
});

it('a lista de cargos lida do edital prevalece sobre a do agregador', function () {
    $edital = ['vagas' => DataAuthority::Edital->value, 'salario' => DataAuthority::Edital->value];
    // Agregador: mesmo cargo escrito de outro jeito, e um cargo com o mesmo nome mas sem dados.
    Cargo::factory()->create(['concurso_id' => $this->keep->id, 'nome' => 'Professor de Ciências', 'vagas' => 2]);
    Cargo::factory()->create(['concurso_id' => $this->keep->id, 'nome' => 'Contador', 'vagas' => null, 'jornada' => '40h']);
    // Banca, lido do edital.
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Professor Ciências', 'vagas' => 1, 'field_authority' => $edital]);
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Contador', 'vagas' => 3, 'jornada' => null, 'field_authority' => $edital]);

    $merged = app(MergeConcursos::class)($this->keep->id, $this->absorb->id);
    $cargos = $merged->cargos()->get()->keyBy('nome');

    expect($cargos->keys()->sort()->values()->all())->toBe(['Contador', 'Professor Ciências'])
        ->and($cargos['Contador']->vagas)->toBe(3)
        ->and($cargos['Contador']->jornada)->toBe('40h')
        ->and($cargos['Contador']->field_authority)->toBe($edital);
});

it('com as duas listas do mesmo nível, fica o cargo com mais autoridade e a união dos demais', function () {
    Cargo::factory()->create(['concurso_id' => $this->keep->id, 'nome' => 'Contador', 'vagas' => 1, 'field_authority' => ['vagas' => DataAuthority::Edital->value]]);
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Contador', 'vagas' => 9]);
    Cargo::factory()->create(['concurso_id' => $this->absorb->id, 'nome' => 'Enfermeiro', 'field_authority' => ['vagas' => DataAuthority::Edital->value]]);

    $merged = app(MergeConcursos::class)($this->keep->id, $this->absorb->id);

    expect($merged->cargos()->pluck('nome')->sort()->values()->all())->toBe(['Contador', 'Enfermeiro'])
        ->and($merged->cargos()->where('nome', 'Contador')->value('vagas'))->toBe(1);
});

it('leva o acompanhamento dos usuários sem perder favorito nem anotação', function () {
    [$ana, $bia] = User::factory()->count(2)->create()->all();
    UserConcurso::query()->create(['user_id' => $ana->id, 'concurso_id' => $this->absorb->id, 'favorito' => true, 'anotacoes' => 'levar RG']);
    UserConcurso::query()->create(['user_id' => $bia->id, 'concurso_id' => $this->keep->id, 'favorito' => false, 'anotacoes' => 'ver edital']);
    UserConcurso::query()->create(['user_id' => $bia->id, 'concurso_id' => $this->absorb->id, 'favorito' => true, 'anotacoes' => 'estudar']);

    app(MergeConcursos::class)($this->keep->id, $this->absorb->id);

    $ana = UserConcurso::query()->where('user_id', $ana->id)->sole();
    $bia = UserConcurso::query()->where('user_id', $bia->id)->sole();
    expect($ana->concurso_id)->toBe($this->keep->id)
        ->and($ana->favorito)->toBeTrue()
        ->and($bia->favorito)->toBeTrue()
        ->and($bia->anotacoes)->toBe("ver edital\n\nestudar");
});

it('recusa juntar concurso público com processo seletivo ou um concurso com ele mesmo', function () {
    $this->absorb->update(['tipo' => 'processo_seletivo']);

    expect(fn() => app(MergeConcursos::class)($this->keep->id, $this->absorb->id))->toThrow(BusinessRuleViolation::class)
        ->and(fn() => app(MergeConcursos::class)($this->keep->id, $this->keep->id))->toThrow(BusinessRuleViolation::class)
        ->and(Concurso::query()->count())->toBe(2);
});

it('com o tipo certo informado, junta mesmo quando as fontes discordaram do tipo', function () {
    $this->absorb->update(['tipo' => 'processo_seletivo']);

    $merged = app(MergeConcursos::class)($this->keep->id, $this->absorb->id, 'processo_seletivo');

    expect($merged->tipo)->toBe('processo_seletivo')
        ->and(Concurso::query()->find($this->absorb->id))->toBeNull()
        ->and(fn() => app(MergeConcursos::class)($this->keep->id, $this->absorb->id, 'estagio'))->toThrow(BusinessRuleViolation::class);
});

it('o comando mostra os dois e junta com --force', function () {
    $this->artisan('concursos:merge', ['keep' => $this->keep->id, 'absorb' => $this->absorb->id, '--force' => true])
        ->expectsOutputToContain("#{$this->absorb->id} juntado em #{$this->keep->id}")
        ->assertSuccessful();

    expect(Concurso::query()->count())->toBe(1);
});
