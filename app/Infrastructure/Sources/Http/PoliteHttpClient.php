<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Http;

use App\Application\Collection\Exceptions\BlockedByBotProtectionException;
use App\Application\Collection\Exceptions\RobotsDisallowedException;
use App\Application\Collection\Exceptions\SourceException;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use LogicException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Cliente HTTP "educado" para coleta:
 * - User-Agent identificável;
 * - respeita robots.txt (cache de 24 h por host);
 * - rate limit por domínio (1 requisição a cada N–M ms, compartilhado entre workers via cache lock);
 * - retries com backoff para erros de rede, 429 e 5xx; timeout;
 * - requisições condicionais (ETag / Last-Modified);
 * - grava o conteúdo bruto no RawStore;
 * - detecta desafios anti-bot e falha explicitamente (sem tentar contornar).
 *
 * Usa o cliente HTTP do Laravel (facade Http) por ser detalhe de infraestrutura e permitir
 * Http::fake() nos testes; configuração, cache e log chegam por injeção.
 */
class PoliteHttpClient
{
    private const int ROBOTS_TTL = 86400;

    private const int META_TTL = 14 * 86400;

    public function __construct(
        private readonly RawStore $store,
        private readonly ScraperSettings $settings,
        private readonly Cache $cache,
        private readonly LoggerInterface $logger,
    ) {}

    public function userAgent(): string
    {
        return $this->settings->fullUserAgent();
    }

    /**
     * @param  array<string, scalar|list<scalar>>  $query
     *
     * @throws SourceException
     */
    public function get(string $url, array $query = [], bool $conditional = true): HttpResult
    {
        $fullUrl = $this->buildUrl($url, $query);
        $host = (string) parse_url($fullUrl, PHP_URL_HOST);

        if (! $this->robotsFor($fullUrl)->isAllowed($fullUrl)) {
            throw new RobotsDisallowedException("robots.txt proíbe a coleta de {$fullUrl}");
        }

        $metaKey = 'http-meta:' . hash('sha256', $fullUrl);
        /** @var array{etag?: string|null, last_modified?: string|null, path?: string, hash?: string, content_type?: string|null}|null $meta */
        $meta = $conditional ? $this->cache->get($metaKey) : null;

        $headers = ['Accept-Language' => 'pt-BR,pt;q=0.9'];
        if (is_array($meta) && isset($meta['path'])) {
            if (! empty($meta['etag'])) {
                $headers['If-None-Match'] = $meta['etag'];
            }
            if (! empty($meta['last_modified'])) {
                $headers['If-Modified-Since'] = $meta['last_modified'];
            }
        }

        $response = $this->throttled($host, fn() => $this->send($fullUrl, $headers));

        if ($response->status() === 304 && is_array($meta) && isset($meta['path'], $meta['hash'])) {
            $body = $this->store->get($meta['path']);
            if ($body !== null) {
                return new HttpResult($fullUrl, 304, $body, $meta['content_type'] ?? null, $meta['hash'], $meta['path'], notModified: true);
            }
        }

        if ($this->isBotChallenge($response)) {
            throw new BlockedByBotProtectionException("{$host} respondeu com desafio anti-bot (HTTP {$response->status()})");
        }

        if (! $response->successful()) {
            throw new SourceException("HTTP {$response->status()} em {$fullUrl}");
        }

        $contentType = $response->header('Content-Type') ?: null;
        $body = $this->toUtf8($response->body(), $contentType);
        ['hash' => $hash, 'path' => $path] = $this->store->put($fullUrl, $body, $contentType);

        $this->cache->put($metaKey, [
            'etag' => $response->header('ETag') ?: null,
            'last_modified' => $response->header('Last-Modified') ?: null,
            'path' => $path,
            'hash' => $hash,
            'content_type' => $contentType,
        ], self::META_TTL);

        return new HttpResult($fullUrl, $response->status(), $body, $contentType, $hash, $path);
    }

    /**
     * POST de formulário (login em serviços que exigem conta, como o INLabs). Respeita robots.txt e o
     * rate limit; não grava no RawStore. Devolve os cookies da resposta.
     *
     * @param  array<string, string>  $form
     *
     * @throws SourceException
     */
    public function postForm(string $url, array $form): HttpResult
    {
        $host = $this->assertAllowed($url);
        $response = $this->throttled($host, fn() => $this->send($url, ['Accept-Language' => 'pt-BR,pt;q=0.9'], $form));

        if ($this->isBotChallenge($response)) {
            throw new BlockedByBotProtectionException("{$host} respondeu com desafio anti-bot (HTTP {$response->status()})");
        }
        if ($response->serverError() || $response->clientError()) {
            throw new SourceException("HTTP {$response->status()} em {$url}");
        }

        $cookies = [];
        foreach ($response->cookies()->toArray() as $cookie) {
            $cookies[(string) $cookie['Name']] = (string) $cookie['Value'];
        }

        return new HttpResult($url, $response->status(), $response->body(), $response->header('Content-Type') ?: null, hash('sha256', $response->body()), null, cookies: $cookies);
    }

    /**
     * Download de arquivo binário (zip, PDF) sem conversão de charset e sem gravar no RawStore
     * (arquivos grandes, baixados uma vez). 404 = arquivo ainda não publicado → null.
     *
     * @param  array<string, string>  $headers
     *
     * @throws SourceException
     */
    public function download(string $url, array $headers = [], ?int $timeout = null): ?HttpResult
    {
        $host = $this->assertAllowed($url);
        $response = $this->throttled($host, fn() => $this->send($url, $headers, timeout: $timeout));

        if ($response->status() === 404) {
            return null;
        }
        if ($this->isBotChallenge($response)) {
            throw new BlockedByBotProtectionException("{$host} respondeu com desafio anti-bot (HTTP {$response->status()})");
        }
        if (! $response->successful()) {
            throw new SourceException("HTTP {$response->status()} em {$url}");
        }

        return new HttpResult($url, $response->status(), $response->body(), $response->header('Content-Type') ?: null, hash('sha256', $response->body()), null);
    }

    /** @return string o host, se o robots.txt permitir a URL */
    private function assertAllowed(string $url): string
    {
        if (! $this->robotsFor($url)->isAllowed($url)) {
            throw new RobotsDisallowedException("robots.txt proíbe a coleta de {$url}");
        }

        return (string) parse_url($url, PHP_URL_HOST);
    }

    public function robotsFor(string $url): RobotsTxt
    {
        $scheme = (string) (parse_url($url, PHP_URL_SCHEME) ?: 'https');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);
        $origin = "{$scheme}://{$host}" . ($port ? ":{$port}" : '');

        $content = $this->cache->remember("robots:{$origin}", self::ROBOTS_TTL, function () use ($origin, $host): string {
            try {
                $response = $this->throttled($host, fn() => $this->send("{$origin}/robots.txt", []));
            } catch (Throwable $e) {
                $this->logger->warning('robots.txt indisponível', ['origin' => $origin, 'error' => $e->getMessage()]);

                return '';
            }

            // 4xx = sem restrições; 5xx = trata como indisponível (permite, mas não cacheia muito)
            return $response->successful() ? $response->body() : '';
        });

        return $content === '' ? RobotsTxt::allowAll() : RobotsTxt::parse($content, $this->userAgent());
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, string>|null  $form  corpo application/x-www-form-urlencoded (POST)
     */
    private function send(string $url, array $headers, ?array $form = null, ?int $timeout = null): Response
    {
        $request = Http::withUserAgent($this->userAgent())
            ->withHeaders($headers)
            ->timeout($timeout ?? $this->settings->timeoutSeconds)
            ->connectTimeout(10)
            ->retry(
                $this->settings->retries,
                fn(int $attempt) => (int) (1000 * 2 ** ($attempt - 1)),
                // Com throw: false o Laravel pode chamar o callback sem exceção (resposta não-2xx).
                fn(?Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError())),
                throw: false,
            );

        return $form === null ? $request->get($url) : $request->asForm()->post($url, $form);
    }

    /**
     * Garante o intervalo mínimo entre requisições ao mesmo host, mesmo com vários workers.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function throttled(string $host, callable $callback): mixed
    {
        $min = $this->settings->minDelayMs;
        $max = max($min, $this->settings->maxDelayMs);
        if ($max <= 0) {
            return $callback();
        }

        $store = $this->cache->getStore();
        if (! $store instanceof LockProvider) {
            throw new LogicException('O cache configurado não suporta locks (necessários para o rate limit).');
        }

        return $store->lock("scrape-lock:{$host}", 120)->block(180, function () use ($host, $min, $max, $callback) {
            $last = (int) $this->cache->get("scrape-last:{$host}", 0);
            $delay = random_int($min, $max);
            $wait = ($last + $delay) - (int) (microtime(true) * 1000);
            if ($wait > 0) {
                usleep($wait * 1000);
            }
            try {
                return $callback();
            } finally {
                $this->cache->put("scrape-last:{$host}", (int) (microtime(true) * 1000), 3600);
            }
        });
    }

    private function isBotChallenge(Response $response): bool
    {
        // AWS WAF (ex.: 202 vazio com x-amzn-waf-action: challenge)
        if (in_array(mb_strtolower((string) $response->header('x-amzn-waf-action')), ['challenge', 'captcha'], true)) {
            return true;
        }
        if (! in_array($response->status(), [403, 429, 503], true)) {
            return false;
        }
        $body = substr($response->body(), 0, 5000);

        return str_contains($body, 'challenges.cloudflare.com')
            || str_contains($body, '<title>Just a moment...</title>')
            || str_contains($body, 'cf-chl-')
            || $response->header('cf-mitigated') === 'challenge';
    }

    private function toUtf8(string $body, ?string $contentType): string
    {
        if (preg_match('/charset=([\w-]+)/i', (string) $contentType, $m) && ! in_array(mb_strtolower($m[1]), ['utf-8', 'utf8'], true)) {
            $converted = @mb_convert_encoding($body, 'UTF-8', $m[1]);

            return $converted !== false ? $converted : $body;
        }

        return $body;
    }

    /** @param  array<string, scalar|list<scalar>>  $query */
    private function buildUrl(string $url, array $query): string
    {
        if ($query === []) {
            return $url;
        }
        // Repete chaves de lista ("territory_ids=1&territory_ids=2"), como as APIs FastAPI esperam.
        $parts = [];
        foreach ($query as $key => $value) {
            foreach ((array) $value as $v) {
                $parts[] = rawurlencode((string) $key) . '=' . rawurlencode((string) $v);
            }
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . implode('&', $parts);
    }
}
