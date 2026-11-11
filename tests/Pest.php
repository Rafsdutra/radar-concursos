<?php

declare(strict_types=1);

use App\Models\Source;
use Database\Seeders\BancaSeeder;
use Database\Seeders\MunicipioSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\UfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\DomCrawler\Crawler;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

function fixtureContents(string $path): string
{
    $full = __DIR__ . '/Fixtures/' . $path;
    if (! is_file($full)) {
        throw new RuntimeException("Fixture não encontrada: {$path}");
    }

    return (string) file_get_contents($full);
}

function fixtureCrawler(string $path, string $url = 'https://example.test/'): Crawler
{
    return new Crawler(fixtureContents($path), $url);
}

/** UFs, municípios do IBGE, bancas e critérios globais. */
function seedReferenceData(): void
{
    test()->seed([UfSeeder::class, MunicipioSeeder::class, BancaSeeder::class, SettingsSeeder::class]);
}

/** @param  array<string, mixed>  $attrs */
function makeSource(string $adapter, array $attrs = []): Source
{
    return Source::factory()->create([
        'adapter_class' => $adapter,
        'config' => ['ufs' => ['PR', 'SC', 'RS', 'MA']],
        ...$attrs,
    ]);
}
