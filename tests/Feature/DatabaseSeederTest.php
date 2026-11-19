<?php

declare(strict_types=1);

use App\Domain\Enums\UserRole;
use App\Models\Banca;
use App\Models\Municipio;
use App\Models\Setting;
use App\Models\Source;
use App\Models\Uf;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    config(['radar.admin.email' => 'admin@test.local', 'radar.admin.password' => 'segredo-forte-123']);
});

it('semeia UFs, municípios do IBGE, bancas, fontes, critérios e admin', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Uf::query()->count())->toBe(27)
        ->and(Uf::query()->where('monitorada', true)->pluck('sigla')->sort()->values()->all())->toBe(['MA', 'PR', 'RS', 'SC'])
        ->and(Municipio::query()->where('uf', 'PR')->count())->toBe(399)
        ->and(Municipio::query()->where('uf', 'SC')->count())->toBe(295)
        ->and(Municipio::query()->where('uf', 'RS')->count())->toBe(497)
        ->and(Municipio::query()->where('uf', 'MA')->count())->toBe(217)
        ->and(Banca::query()->where('sigla', 'FUNDATEC')->exists())->toBeTrue()
        ->and(Source::query()->where('slug', 'querido-diario')->exists())->toBeTrue()
        ->and(Source::query()->where('ativa', true)->pluck('slug')->sort()->values()->all())->toBe(['concursos-no-brasil', 'doe-ma', 'doe-pr', 'doe-rs', 'doe-sc', 'fundacao-sousandrade', 'gran-cursos', 'la-salle', 'objetiva', 'pci-concursos', 'querido-diario'])
        ->and(Source::query()->where('slug', 'jc-concursos')->value('disabled_reason'))->toContain('anti-bot')
        ->and(Source::query()->where('slug', 'fundatec')->value('disabled_reason'))->toContain('AWS WAF')
        ->and(Source::query()->where('slug', 'legalle')->value('disabled_reason'))->toContain('robots.txt')
        ->and(Setting::interestCriteria()->salarioMinimoCentavos)->toBe(400_000);

    $admin = User::query()->where('email', 'admin@test.local')->firstOrFail();
    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->filterProfiles()->where('is_default', true)->count())->toBe(1)
        ->and($admin->notificationPreferences()->count())->toBeGreaterThan(0);
});

it('normaliza o nome dos municípios', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Municipio::query()->find(4125506)?->nome_normalizado)->toBe('sao jose dos pinhais');
});

it('é idempotente', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Municipio::query()->count())->toBe(1408)
        ->and(User::query()->count())->toBe(1)
        ->and(Banca::query()->count())->toBe(count(json_decode((string) file_get_contents(database_path('seeders/data/bancas.json')), true)));
});

it('aponta toda fonte ativa do seed para um adapter que existe', function () {
    $sources = json_decode((string) file_get_contents(database_path('seeders/data/sources.json')), true, flags: JSON_THROW_ON_ERROR);

    foreach (array_filter($sources, fn(array $s) => $s['ativa'] ?? false) as $s) {
        expect(class_exists($s['adapter_class']))->toBeTrue("Adapter inexistente: {$s['adapter_class']}")
            ->and(is_subclass_of($s['adapter_class'], App\Application\Collection\Contracts\SourceAdapter::class))->toBeTrue();
    }
});
