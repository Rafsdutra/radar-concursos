<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Normalization\TextNormalizer;
use App\Models\Municipio;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Municípios do IBGE das UFs monitoradas.
 * Fonte: servicodados.ibge.gov.br/api/v1/localidades (snapshot em data/municipios_ibge.csv).
 */
class MunicipioSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/municipios_ibge.csv');
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Não foi possível abrir {$path}");
        }

        fgetcsv($handle, escape: ''); // cabeçalho
        $batch = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if (count($row) < 3) {
                continue;
            }
            [$ibge, $uf, $nome] = $row;
            $batch[] = [
                'ibge_id' => (int) $ibge,
                'uf' => (string) $uf,
                'nome' => (string) $nome,
                'nome_normalizado' => TextNormalizer::normalize((string) $nome),
            ];
            if (count($batch) === 500) {
                $this->flush($batch);
                $batch = [];
            }
        }
        fclose($handle);
        $this->flush($batch);
    }

    /** @param  list<array<string, mixed>>  $batch */
    private function flush(array $batch): void
    {
        if ($batch !== []) {
            Municipio::query()->upsert($batch, ['ibge_id'], ['uf', 'nome', 'nome_normalizado']);
        }
    }
}
