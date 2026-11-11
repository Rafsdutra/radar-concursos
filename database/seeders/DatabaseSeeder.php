<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeds de produção: idempotentes, podem rodar a cada deploy.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UfSeeder::class,
            MunicipioSeeder::class,
            BancaSeeder::class,
            SourceSeeder::class,
            SettingsSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
