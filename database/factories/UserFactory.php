<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::User,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            // Preferências (declaradas porque Model::shouldBeStrict() exige os atributos lidos)
            'timezone' => 'America/Sao_Paulo',
            'quiet_hours_start' => null,
            'quiet_hours_end' => null,
            'digest_time' => '07:00',
            'deadline_reminder_days' => null,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn() => ['role' => UserRole::Admin]);
    }

    public function unverified(): static
    {
        return $this->state(fn() => ['email_verified_at' => null]);
    }
}
