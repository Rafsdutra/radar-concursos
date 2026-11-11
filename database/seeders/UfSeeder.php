<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Uf;
use Illuminate\Database\Seeder;

/**
 * Todas as 27 UFs (órgãos federais podem lotar vagas em qualquer uma);
 * PR, SC, RS e MA vêm marcadas como monitoradas.
 */
class UfSeeder extends Seeder
{
    public const array MONITORADAS = ['PR', 'SC', 'RS', 'MA'];

    private const array UFS = [
        ['AC', 'Acre', 12, 'Norte'], ['AL', 'Alagoas', 27, 'Nordeste'], ['AP', 'Amapá', 16, 'Norte'],
        ['AM', 'Amazonas', 13, 'Norte'], ['BA', 'Bahia', 29, 'Nordeste'], ['CE', 'Ceará', 23, 'Nordeste'],
        ['DF', 'Distrito Federal', 53, 'Centro-Oeste'], ['ES', 'Espírito Santo', 32, 'Sudeste'],
        ['GO', 'Goiás', 52, 'Centro-Oeste'], ['MA', 'Maranhão', 21, 'Nordeste'],
        ['MT', 'Mato Grosso', 51, 'Centro-Oeste'], ['MS', 'Mato Grosso do Sul', 50, 'Centro-Oeste'],
        ['MG', 'Minas Gerais', 31, 'Sudeste'], ['PA', 'Pará', 15, 'Norte'], ['PB', 'Paraíba', 25, 'Nordeste'],
        ['PR', 'Paraná', 41, 'Sul'], ['PE', 'Pernambuco', 26, 'Nordeste'], ['PI', 'Piauí', 22, 'Nordeste'],
        ['RJ', 'Rio de Janeiro', 33, 'Sudeste'], ['RN', 'Rio Grande do Norte', 24, 'Nordeste'],
        ['RS', 'Rio Grande do Sul', 43, 'Sul'], ['RO', 'Rondônia', 11, 'Norte'], ['RR', 'Roraima', 14, 'Norte'],
        ['SC', 'Santa Catarina', 42, 'Sul'], ['SP', 'São Paulo', 35, 'Sudeste'], ['SE', 'Sergipe', 28, 'Nordeste'],
        ['TO', 'Tocantins', 17, 'Norte'],
    ];

    public function run(): void
    {
        $rows = array_map(static fn(array $u): array => [
            'sigla' => $u[0],
            'nome' => $u[1],
            'ibge_id' => $u[2],
            'regiao' => $u[3],
            'monitorada' => in_array($u[0], self::MONITORADAS, true),
        ], self::UFS);

        // Não sobrescreve "monitorada" se o admin já mudou.
        Uf::query()->upsert($rows, ['sigla'], ['nome', 'ibge_id', 'regiao']);
    }
}
