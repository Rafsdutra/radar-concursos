<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Banca;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Lista inicial de bancas (editável pelo dashboard). Só cria as que não existem,
 * para não sobrescrever ajustes feitos pelo admin.
 */
class BancaSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{nome: string, sigla: string, site: string, ufs_atuacao: list<string>, aliases: list<string>}> $bancas */
        $bancas = json_decode((string) file_get_contents(database_path('seeders/data/bancas.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($bancas as $b) {
            Banca::query()->firstOrCreate(
                ['slug' => Str::slug($b['sigla'])],
                [
                    'nome' => $b['nome'],
                    'sigla' => $b['sigla'],
                    'site' => $b['site'],
                    'ufs_atuacao' => $b['ufs_atuacao'],
                    'aliases' => $b['aliases'],
                    'ativa' => true,
                ],
            );
        }
    }
}
