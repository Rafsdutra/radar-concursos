<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\Esfera;
use App\Domain\Enums\Poder;
use App\Models\Orgao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Requer as UFs semeadas (UfSeeder) por causa da FK.
 *
 * @extends Factory<Orgao>
 */
class OrgaoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nome' => 'Prefeitura Municipal de ' . fake()->unique()->city(),
            'esfera' => Esfera::Municipal,
            'poder' => Poder::Executivo,
            'uf' => fake()->randomElement(['PR', 'SC', 'RS', 'MA']),
        ];
    }
}
