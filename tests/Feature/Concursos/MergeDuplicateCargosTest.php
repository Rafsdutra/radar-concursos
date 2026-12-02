<?php

declare(strict_types=1);

use App\Domain\Enums\DataAuthority;
use App\Models\Cargo;
use App\Models\Concurso;

beforeEach(function () {
    seedReferenceData();
});

it('lista sem mexer e, com --apply, junta o cargo com sigla ao por extenso', function () {
    $cro = Concurso::factory()->create();
    Cargo::factory()->for($cro)->create(['nome' => 'Analista de Conteúdo e IA', 'vagas' => 1, 'jornada' => '40h']);
    Cargo::factory()->for($cro)->create(['nome' => 'Analista de Conteúdo e Inteligência Artificial', 'vagas' => null, 'jornada' => null]);
    Cargo::factory()->for($cro)->create(['nome' => 'Fiscal']);
    // Mesmo nome em outro concurso não é duplicado.
    Cargo::factory()->for(Concurso::factory())->create(['nome' => 'Analista de Conteúdo e IA']);

    $this->artisan('cargos:merge-duplicates')
        ->expectsOutputToContain('1 cargo(s) duplicado(s) encontrado(s)')
        ->assertSuccessful();
    expect(Cargo::query()->count())->toBe(4);

    $this->artisan('cargos:merge-duplicates --apply')
        ->expectsOutputToContain('1 cargo(s) duplicado(s) juntado(s)')
        ->assertSuccessful();

    $cargos = $cro->cargos()->orderBy('nome')->get();
    expect($cargos->pluck('nome')->all())->toBe(['Analista de Conteúdo e Inteligência Artificial', 'Fiscal'])
        // O que sai completa os campos vazios do que fica.
        ->and($cargos[0]->vagas)->toBe(1)
        ->and($cargos[0]->jornada)->toBe('40h');
});

it('fica o de maior autoridade, mesmo com o nome curto', function () {
    $c = Concurso::factory()->create();
    Cargo::factory()->for($c)->create(['nome' => 'Analista de TI', 'field_authority' => ['nome' => DataAuthority::Edital->value]]);
    Cargo::factory()->for($c)->create(['nome' => 'Analista de Tecnologia da Informação']);

    $this->artisan('cargos:merge-duplicates --apply')->assertSuccessful();

    expect($c->cargos()->pluck('nome')->all())->toBe(['Analista de TI']);
});
