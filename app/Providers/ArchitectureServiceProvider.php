<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Collection\CheckSourceHealth;
use App\Application\Collection\Contracts\AdapterResolver;
use App\Application\Collection\SourceHealthEvaluator;
use App\Application\Contracts\AlertSender;
use App\Application\Contracts\BancaCatalog;
use App\Application\Contracts\ConcursoSearch;
use App\Application\Contracts\CountCache;
use App\Application\Contracts\DocumentFetcher;
use App\Application\Contracts\DocumentTextExtractor;
use App\Application\Contracts\DuplicateCandidateFinder;
use App\Application\Contracts\EditalParser;
use App\Application\Contracts\Geography;
use App\Application\Contracts\InterestCriteriaRepository;
use App\Application\Contracts\JobScheduler;
use App\Application\Contracts\Mutex;
use App\Application\Contracts\StructuredExtractor;
use App\Application\Contracts\TransactionRunner;
use App\Application\Documents\ExtractWithLlm;
use App\Application\Documents\ProcessDocument;
use App\Application\Notifications\DispatchConcursoEvents;
use App\Infrastructure\Documents\AnthropicStructuredExtractor;
use App\Infrastructure\Documents\DocumentTextReader;
use App\Infrastructure\Documents\EditalTextParser;
use App\Infrastructure\Documents\PoliteDocumentFetcher;
use App\Infrastructure\Notifications\LaravelAlertSender;
use App\Infrastructure\Persistence\ConcursoListingQuery;
use App\Infrastructure\Persistence\DatabaseTransactionRunner;
use App\Infrastructure\Persistence\EloquentBancaCatalog;
use App\Infrastructure\Persistence\EloquentDuplicateCandidateFinder;
use App\Infrastructure\Persistence\EloquentGeography;
use App\Infrastructure\Persistence\SettingsInterestCriteriaRepository;
use App\Infrastructure\Queue\QueueJobScheduler;
use App\Infrastructure\Sources\AdapterFactory;
use App\Infrastructure\Sources\Http\RawStore;
use App\Infrastructure\Sources\Http\ScraperSettings;
use App\Infrastructure\Support\CacheMutex;
use App\Infrastructure\Support\SystemClock;
use App\Infrastructure\Support\VersionedCountCache;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Composição (Dependency Inversion): liga as portas da camada Application às
 * implementações da Infrastructure. É o único lugar que conhece os dois lados.
 */
final class ArchitectureServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        AdapterResolver::class => AdapterFactory::class,
        BancaCatalog::class => EloquentBancaCatalog::class,
        ConcursoSearch::class => ConcursoListingQuery::class,
        DuplicateCandidateFinder::class => EloquentDuplicateCandidateFinder::class,
        Geography::class => EloquentGeography::class,
        InterestCriteriaRepository::class => SettingsInterestCriteriaRepository::class,
        JobScheduler::class => QueueJobScheduler::class,
        DocumentFetcher::class => PoliteDocumentFetcher::class,
        DocumentTextExtractor::class => DocumentTextReader::class,
        EditalParser::class => EditalTextParser::class,
    ];

    /** @var array<class-string, class-string> */
    public array $singletons = [
        ClockInterface::class => SystemClock::class,
    ];

    public function register(): void
    {
        $this->app->bind(TransactionRunner::class, fn(Application $app) => new DatabaseTransactionRunner($app->make(ConnectionInterface::class)));

        $this->app->bind(Mutex::class, function (Application $app): Mutex {
            $store = $app->make(CacheRepository::class)->getStore();
            if (! $store instanceof LockProvider) {
                throw new LogicException('O cache configurado não suporta locks.');
            }

            return new CacheMutex($store);
        });

        $this->app->bind(SourceHealthEvaluator::class, fn(Application $app) => new SourceHealthEvaluator(
            $app->make(ClockInterface::class),
            (int) $app->make(Config::class)->get('radar.health.max_hours_without_success', 24),
        ));

        $this->app->bind(CountCache::class, fn(Application $app) => new VersionedCountCache($app->make(CacheRepository::class)));

        $this->app->bind(AlertSender::class, LaravelAlertSender::class);
        $this->app->when(LaravelAlertSender::class)->needs('$appUrl')
            ->give(fn(Application $app) => (string) $app->make(Config::class)->get('app.url'));
        $this->app->when(DispatchConcursoEvents::class)->needs('$maxEventAgeHours')
            ->give(fn(Application $app) => (int) $app->make(Config::class)->get('radar.notifications.max_event_age_hours', 48));

        $this->app->bind(StructuredExtractor::class, fn(Application $app) => new AnthropicStructuredExtractor(
            apiKey: (string) $app->make(Config::class)->get('radar.llm.api_key', ''),
            model: (string) $app->make(Config::class)->get('radar.llm.model', 'claude-opus-5-5'),
            timeoutSeconds: (float) $app->make(Config::class)->get('radar.llm.timeout', 120),
            logger: $app->make(LoggerInterface::class),
        ));
        $this->app->bind(ExtractWithLlm::class, fn(Application $app) => new ExtractWithLlm(
            extractor: $app->make(StructuredExtractor::class),
            clock: $app->make(ClockInterface::class),
            logger: $app->make(LoggerInterface::class),
            enabled: (bool) $app->make(Config::class)->get('radar.llm.enabled', false),
            dailyLimit: (int) $app->make(Config::class)->get('radar.llm.daily_limit', 50),
            maxInputChars: (int) $app->make(Config::class)->get('radar.llm.max_input_chars', 200000),
        ));

        $this->app->when(CheckSourceHealth::class)->needs('$maxHoursWithoutSuccess')
            ->give(fn(Application $app) => (int) $app->make(Config::class)->get('radar.health.max_hours_without_success', 24));
        $this->app->when(QueueJobScheduler::class)->needs('$documentsEnabled')
            ->give(fn(Application $app) => (bool) $app->make(Config::class)->get('radar.documents.enabled', true));
        $this->app->when(ProcessDocument::class)->needs('$llmEnabled')
            ->give(fn(Application $app) => (bool) $app->make(Config::class)->get('radar.llm.enabled', false));

        $this->app->bind(ScraperSettings::class, fn(Application $app) => ScraperSettings::fromArray((array) $app->make(Config::class)->get('radar.scraper', [])));

        $this->app->bind(RawStore::class, fn(Application $app) => new RawStore((string) $app->make(Config::class)->get('radar.scraper.raw_disk', 'local')));
    }
}
