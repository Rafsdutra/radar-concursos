<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use App\Application\Contracts\CountCache;
use Illuminate\Contracts\Cache\Repository;

/** CountCache sobre o cache do Laravel (Redis em produção), com versão por escopo. */
final readonly class VersionedCountCache implements CountCache
{
    public function __construct(
        private Repository $cache,
        private int $ttlSeconds = 300,
    ) {}

    public function remember(string $key, array $scopes, callable $compute): mixed
    {
        $versions = array_map(fn(string $s) => $s . '@' . $this->version($s), $scopes);
        $cacheKey = 'counts:' . hash('xxh128', $key . '|' . implode('|', $versions));
        if ($this->cache->has($cacheKey)) {
            return $this->cache->get($cacheKey);
        }
        $value = $compute();
        $this->cache->put($cacheKey, $value, $this->ttlSeconds);

        return $value;
    }

    public function bump(string $scope): void
    {
        // Valor novo e único (não depende de incremento atômico nem de a chave existir).
        $this->cache->forever("counts-version:{$scope}", bin2hex(random_bytes(6)));
    }

    private function version(string $scope): string
    {
        return (string) $this->cache->rememberForever("counts-version:{$scope}", static fn() => '0');
    }
}
