<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Users\ProvisionUserDefaults;
use App\Domain\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Cria o administrador inicial a partir de ADMIN_EMAIL / ADMIN_PASSWORD.
 * Se ADMIN_PASSWORD estiver vazio, gera uma senha aleatória e a exibe uma única vez
 * no console (nunca vai para o log).
 */
class AdminUserSeeder extends Seeder
{
    public function run(ProvisionUserDefaults $provision): void
    {
        $email = (string) config('radar.admin.email');
        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        $password = (string) config('radar.admin.password');
        $generated = $password === '';
        if ($generated) {
            $password = Str::password(20, symbols: false);
        }

        $user = new User([
            'name' => (string) config('radar.admin.name'),
            'email' => $email,
            'password' => $password,
        ]);
        $user->role = UserRole::Admin;
        $user->email_verified_at = now();
        $user->save();

        $provision($user);

        $this->command?->info("Admin criado: {$email}");
        if ($generated) {
            $this->command?->warn("Senha gerada (anote, não será exibida novamente): {$password}");
        }
    }
}
