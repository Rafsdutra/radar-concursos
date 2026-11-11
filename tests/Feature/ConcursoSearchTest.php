<?php

declare(strict_types=1);

use App\Models\Concurso;
use App\Models\Orgao;
use Database\Seeders\UfSeeder;

beforeEach(function () {
    $this->seed(UfSeeder::class);
});

it('busca em português ignorando acentos e flexões', function () {
    $orgao = Orgao::factory()->create(['nome' => 'Prefeitura de São José dos Pinhais', 'uf' => 'PR']);
    $alvo = Concurso::factory()->for($orgao)->create([
        'titulo' => 'Concurso Prefeitura de São José dos Pinhais',
        'search_text' => 'Prefeitura de São José dos Pinhais Analista de Informática Técnico em Enfermagem',
    ]);
    Concurso::factory()->create(['search_text' => 'Tribunal de Justiça Oficial de Justiça']);

    expect(Concurso::query()->search('sao jose')->pluck('id')->all())->toBe([$alvo->id])
        ->and(Concurso::query()->search('informatica')->pluck('id')->all())->toBe([$alvo->id])
        ->and(Concurso::query()->search('técnicos enfermagem')->pluck('id')->all())->toBe([$alvo->id]);
});

it('tem as extensões de busca habilitadas', function () {
    $ext = collect(DB::select('select extname from pg_extension'))->pluck('extname');

    expect($ext)->toContain('unaccent', 'pg_trgm');
});
