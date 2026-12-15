<?php

declare(strict_types=1);

use App\Domain\Enums\DataAuthority;
use App\Models\Cargo;
use App\Models\Concurso;

beforeEach(function () {
    seedReferenceData();
});

it('lista sem apagar e, com --apply, tira os cargos inválidos (menos os da revisão manual)', function () {
    $cro = Concurso::factory()->create();
    Cargo::factory()->for($cro)->create(['nome' => 'Fiscal']);
    Cargo::factory()->for($cro)->create(['nome' => 'R$ 100,00 para cargos de nível superior']);
    Cargo::factory()->for($cro)->create(['nome' => 'Requisitos', 'field_authority' => ['nome' => DataAuthority::Manual->value]]);

    $lixo = Concurso::factory()->create();
    Cargo::factory()->for($lixo)->create(['nome' => 'Prova objetiva']);

    $this->artisan('cargos:prune-invalid')
        ->expectsOutputToContain('2 cargo(s) inválido(s) encontrado(s)')
        ->assertSuccessful();
    expect(Cargo::query()->count())->toBe(4);

    $this->artisan('cargos:prune-invalid --apply')
        ->expectsOutputToContain('2 cargo(s) inválido(s) removido(s)')
        ->assertSuccessful();

    expect($cro->cargos()->pluck('nome')->sort()->values()->all())->toBe(['Fiscal', 'Requisitos'])
        // O concurso que ficou sem cargo ganha o genérico.
        ->and($lixo->cargos()->pluck('nome')->all())->toBe(['Vários cargos']);
});

it('tira disciplina da prova sem vaga nem salário, mas mantém a área de Professor com vagas', function () {
    $c = Concurso::factory()->create();
    Cargo::factory()->for($c)->create(['nome' => 'Matemática', 'vagas' => 17]);
    Cargo::factory()->for($c)->create(['nome' => 'Língua Portuguesa', 'vagas' => null, 'salario_base' => null, 'remuneracao_total' => null]);

    $this->artisan('cargos:prune-invalid --apply')->assertSuccessful();

    expect($c->cargos()->pluck('nome')->all())->toBe(['Matemática']);
});
