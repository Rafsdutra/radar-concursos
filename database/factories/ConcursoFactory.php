<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\ConcursoStatus;
use App\Models\Concurso;
use App\Models\Orgao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Requer as UFs semeadas (UfSeeder) por causa da FK.
 *
 * @extends Factory<Concurso>
 */
class ConcursoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'orgao_id' => Orgao::factory(),
            'uf' => fn(array $attrs) => Orgao::query()->findOrFail($attrs['orgao_id'])->uf,
            'esfera' => fn(array $attrs) => Orgao::query()->findOrFail($attrs['orgao_id'])->esfera,
            'poder' => 'executivo',
            'status' => ConcursoStatus::InscricoesAbertas,
            'titulo' => 'Concurso ' . fake()->words(3, true),
            'numero_edital' => fake()->numerify('##/2026'),
            'ano' => 2026,
            'inscricao_inicio' => now()->subDays(5)->toDateString(),
            'inscricao_fim' => now()->addDays(10)->toDateString(),
            'fingerprint' => fake()->unique()->sha256(),
            'search_text' => '',
            'first_seen_at' => now(),
            'matches_filter' => true,
        ];
    }
}
