<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Filtering\FilterCriteria;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        Setting::query()->firstOrCreate(
            ['key' => Setting::INTEREST_CRITERIA],
            ['value' => FilterCriteria::defaults()->toArray()],
        );
    }
}
