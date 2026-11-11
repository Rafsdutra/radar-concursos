<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\Escolaridade;
use App\Models\Cargo;
use App\Models\Concurso;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cargo>
 */
class CargoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $salario = fake()->numberBetween(3_000_00, 12_000_00);

        return [
            'concurso_id' => Concurso::factory(),
            'nome' => fake()->unique()->jobTitle(),
            'escolaridade' => Escolaridade::Superior,
            'vagas' => fake()->numberBetween(1, 20),
            'salario_base' => $salario,
            'remuneracao_total' => $salario,
            'is_ti' => false,
        ];
    }

    public function ti(): static
    {
        return $this->state(fn() => ['nome' => 'Analista de Tecnologia da Informação', 'is_ti' => true, 'area' => 'ti']);
    }
}
