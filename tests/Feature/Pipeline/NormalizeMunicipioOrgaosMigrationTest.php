<?php

declare(strict_types=1);

use App\Models\Concurso;
use App\Models\Orgao;
use Illuminate\Support\Facades\DB;

it('junta "município de X" com "prefeitura de X" e renomeia os demais', function () {
    seedReferenceData();
    // Direto na tabela: o model já normalizaria "município de" ao salvar.
    $orgao = fn(string $key) => Orgao::query()->findOrFail(DB::table('orgaos')->insertGetId(
        ['nome' => $key, 'nome_normalizado' => $key, 'uf' => 'RS', 'esfera' => 'municipal', 'created_at' => now(), 'updated_at' => now()],
    ));
    $prefeitura = $orgao('prefeitura de novo xingu');
    $municipio = $orgao('municipio de novo xingu');
    $sozinho = $orgao('municipio do rio grande');
    $concurso = Concurso::factory()->create(['orgao_id' => $municipio->id]);

    (require database_path('migrations/2026_11_16_100000_normalize_municipio_orgaos.php'))->up();

    expect($concurso->fresh()->orgao_id)->toBe($prefeitura->id)
        ->and(Orgao::query()->find($municipio->id))->toBeNull()
        ->and($sozinho->fresh()->nome_normalizado)->toBe('prefeitura de rio grande');
});
