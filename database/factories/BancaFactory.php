<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Banca;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Banca>
 */
class BancaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $sigla = strtoupper(fake()->unique()->lexify('???'));

        return [
            'nome' => "Instituto {$sigla}",
            'sigla' => $sigla,
            'slug' => Str::slug($sigla),
            'site' => fake()->url(),
            'aliases' => [],
            'ufs_atuacao' => ['PR'],
            'ativa' => true,
        ];
    }
}
