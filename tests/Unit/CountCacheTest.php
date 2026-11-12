<?php

declare(strict_types=1);

use App\Application\Contracts\CountCache;
use App\Infrastructure\Support\VersionedCountCache;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;

it('reaproveita a contagem até a versão do escopo mudar', function () {
    $cache = new VersionedCountCache(new Repository(new ArrayStore()));
    $calls = 0;
    $count = function () use (&$calls) {
        return ++$calls;
    };

    expect($cache->remember('k', [CountCache::CONCURSOS, 'user:1'], $count))->toBe(1)
        ->and($cache->remember('k', [CountCache::CONCURSOS, 'user:1'], $count))->toBe(1);

    $cache->bump('user:2'); // outro usuário: não afeta
    expect($cache->remember('k', [CountCache::CONCURSOS, 'user:1'], $count))->toBe(1);

    $cache->bump(CountCache::CONCURSOS);
    expect($cache->remember('k', [CountCache::CONCURSOS, 'user:1'], $count))->toBe(2);

    $cache->bump('user:1');
    expect($cache->remember('k', [CountCache::CONCURSOS, 'user:1'], $count))->toBe(3);
});
