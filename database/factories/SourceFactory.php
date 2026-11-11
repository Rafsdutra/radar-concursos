<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\SourceType;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $nome = fake()->unique()->company();

        return [
            'slug' => Str::slug($nome),
            'nome' => $nome,
            'tipo' => SourceType::Agregador,
            'adapter_class' => 'App\\Infrastructure\\Sources\\Adapters\\FakeAdapter',
            'base_url' => fake()->url(),
            'config' => [],
            'ativa' => true,
            'frequencia_minutos' => 180,
            'prioridade' => 100,
        ];
    }
}
