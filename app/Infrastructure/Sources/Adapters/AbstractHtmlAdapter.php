<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Adapters;

use App\Application\Collection\Contracts\ReportsListingErrors;
use App\Application\Collection\Contracts\SourceAdapter;
use App\Application\Collection\DTO\SourceHealth;
use App\Application\Collection\Exceptions\BlockedByBotProtectionException;
use App\Application\Collection\Exceptions\RobotsDisallowedException;
use App\Application\Collection\Exceptions\SourceException;
use App\Infrastructure\Sources\Extraction\NewsTextExtractor;
use App\Infrastructure\Sources\Http\HttpResult;
use App\Infrastructure\Sources\Http\PoliteHttpClient;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

abstract class AbstractHtmlAdapter implements ReportsListingErrors, SourceAdapter
{
    /** @var list<array{message: string, url: string|null}> */
    protected array $listingErrors = [];

    /** @param  array<string, mixed>  $config */
    public function __construct(
        protected readonly Source $source,
        protected readonly PoliteHttpClient $http,
        protected readonly NewsTextExtractor $extractor,
        protected readonly ClockInterface $clock,
        protected readonly array $config = [],
    ) {}

    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->clock->now())->startOfDay();
    }

    public function health(): SourceHealth
    {
        $start = microtime(true);
        try {
            $this->http->get($this->baseUrl() . '/', conditional: false);
        } catch (Throwable $e) {
            return SourceHealth::fail($e->getMessage());
        }

        return SourceHealth::ok(latencyMs: (int) ((microtime(true) - $start) * 1000));
    }

    /** @return list<array{message: string, url: string|null}> */
    public function listingErrors(): array
    {
        return $this->listingErrors;
    }

    /**
     * Baixa uma página de listagem; se falhar (exceto robots/anti-bot, que param a fonte),
     * registra o erro e devolve null para o adapter seguir com as outras páginas.
     */
    protected function fetchListingPage(string $url): ?HttpResult
    {
        try {
            return $this->http->get($url);
        } catch (RobotsDisallowedException|BlockedByBotProtectionException $e) {
            throw $e;
        } catch (SourceException $e) {
            $this->listingErrors[] = ['message' => $e->getMessage(), 'url' => $url];

            return null;
        }
    }

    protected function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? $this->source->base_url), '/');
    }

    /** @return list<string> */
    protected function ufs(): array
    {
        $ufs = $this->config['ufs'] ?? ['PR', 'SC', 'RS', 'MA'];

        return array_values(array_map(static fn($u) => mb_strtoupper((string) $u), (array) $ufs));
    }

    protected function crawler(HttpResult $result): Crawler
    {
        return new Crawler($result->body, $result->url);
    }

    /**
     * Blocos de texto (parágrafos, itens de lista e títulos) em ordem de documento.
     *
     * @param  list<string>  $excludeAncestors  seletores CSS cujos descendentes são ignorados
     * @return list<array{type: string, text: string}>
     */
    protected function blocks(Crawler $root, array $excludeAncestors = []): array
    {
        $blocks = [];
        $exclude = implode(', ', $excludeAncestors);

        $root->filter('p, li, h2, h3, h4')->each(function (Crawler $node) use (&$blocks, $exclude): void {
            if ($exclude !== '' && $node->closest($exclude) !== null) {
                return;
            }
            $tag = $node->nodeName();
            // <li> que contém <p> já é coberto pelos parágrafos
            if ($tag === 'li' && $node->filter('p')->count() > 0) {
                return;
            }
            $blocks[] = [
                'type' => match ($tag) {
                    'li' => 'li',
                    'p' => 'p',
                    default => 'h',
                },
                'text' => $node->text('', true),
            ];
        });

        return $blocks;
    }

    protected function text(Crawler $node, string $selector): ?string
    {
        $found = $node->filter($selector);
        if ($found->count() === 0) {
            return null;
        }
        $text = trim($found->first()->text('', true));

        return $text === '' ? null : $text;
    }

    protected function attr(Crawler $node, string $selector, string $attr): ?string
    {
        $found = $node->filter($selector);
        if ($found->count() === 0) {
            return null;
        }
        $value = $found->first()->attr($attr);

        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
