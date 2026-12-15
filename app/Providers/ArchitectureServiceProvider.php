<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Collection\CheckSourceHealth;
use App\Application\Collection\Contracts\AdapterResolver;
use App\Application\Collection\SourceHealthEvaluator;
use App\Application\Concursos\ConcursoClassifier;
use App\Application\Concursos\ReviewCargoNames;
use App\Application\Contracts\AlertSender;
use App\Application\Contracts\BancaCatalog;
use App\Application\Contracts\BatchStructuredExtractor;
use App\Application\Contracts\CalendarSource;
use App\Application\Contracts\CargoNameJudge;
use App\Application\Contracts\ConcursoSearch;
use App\Application\Contracts\CountCache;
use App\Application\Contracts\DocumentFetcher;
use App\Application\Contracts\DocumentTextExtractor;
use App\Application\Contracts\DuplicateCandidateFinder;
use App\Application\Contracts\EditalParser;
use App\Application\Contracts\EvaluationDataset;
use App\Application\Contracts\Geography;
use App\Application\Contracts\InterestCriteriaRepository;
use App\Application\Contracts\JobScheduler;
use App\Application\Contracts\LlmQueue;
use App\Application\Contracts\LlmSwitch;
use App\Application\Contracts\Mutex;
use App\Application\Contracts\ReconciliationSandbox;
use App\Application\Contracts\ReviewQueueQuery;
use App\Application\Contracts\StructuredExtractor;
use App\Application\Contracts\TransactionRunner;
use App\Application\Documents\BuildLlmRequest;
use App\Application\Documents\ExtractWithLlm;
use App\Application\Documents\LlmControl;
use App\Application\Documents\ProcessDocument;
use App\Application\Documents\RecordLlmExtraction;
use App\Application\Documents\SubmitLlmBatch;
use App\Application\Notifications\DispatchConcursoEvents;
use App\Infrastructure\Documents\AnthropicBatchExtractor;
use App\Infrastructure\Documents\AnthropicCargoNameJudge;
use App\Infrastructure\Documents\AnthropicEditalPrompt;
use App\Infrastructure\Documents\AnthropicStructuredExtractor;
use App\Infrastructure\Documents\DocumentTextReader;
use App\Infrastructure\Documents\EditalTextParser;
use App\Infrastructure\Documents\PoliteDocumentFetcher;
use App\Infrastructure\Evaluation\DatabaseReconciliationSandbox;
use App\Infrastructure\Evaluation\FixtureEvaluationDataset;
use App\Infrastructure\Notifications\LaravelAlertSender;
use App\Infrastructure\Persistence\ConcursoListingQuery;
use App\Infrastructure\Persistence\DatabaseTransactionRunner;
use App\Infrastructure\Persistence\EloquentBancaCatalog;
use App\Infrastructure\Persistence\EloquentCalendarSource;
use App\Infrastructure\Persistence\EloquentDuplicateCandidateFinder;
use App\Infrastructure\Persistence\EloquentGeography;
use App\Infrastructure\Persistence\EloquentLlmQueue;
use App\Infrastructure\Persistence\EloquentReviewQueueQuery;
use App\Infrastructure\Persistence\SettingsInterestCriteriaRepository;
use App\Infrastructure\Persistence\SettingsLlmSwitch;
use App\Infrastructure\Queue\QueueJobScheduler;
use App\Infrastructure\Sources\AdapterFactory;
use App\Infrastructure\Sources\Http\InlabsSettings;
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
        LlmQueue::class => EloquentLlmQueue::class,
        ReviewQueueQuery::class => EloquentReviewQueueQuery::class,
        CalendarSource::class => EloquentCalendarSource::class,
        DocumentFetcher::class => PoliteDocumentFetcher::class,
        DocumentTextExtractor::class => DocumentTextReader::class,
        EditalParser::class => EditalTextParser::class,
        ReconciliationSandbox::class => DatabaseReconciliationSandbox::class,
    ];

    /** @var array<class-string, class-string> */
    public array $singletons = [
        ClockInterface::class => SystemClock::class,
    ];

    public function register(): void
    {
        $this->app->bind(TransactionRunner::class, fn(Application $app) => new DatabaseTransactionRunner($app->make(ConnectionInterface::class)));
        $this->app->bind(EvaluationDataset::class, fn() => new FixtureEvaluationDataset(base_path('tests/Fixtures/eval')));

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

        // Extração de editais via LLM: lote (fluxo normal, metade do preço) e chamada na hora (documents:llm).
        $llm = fn(Application $app, string $key, mixed $default = null): mixed => $app->make(Config::class)->get("radar.llm.{$key}", $default);
        $this->app->bind(AnthropicEditalPrompt::class, fn(Application $app) => new AnthropicEditalPrompt(
            store: $app->make(RawStore::class),
            model: (string) $llm($app, 'model', 'claude-opus-5-5'),
        ));
        $this->app->bind(StructuredExtractor::class, fn(Application $app) => new AnthropicStructuredExtractor(
            apiKey: (string) $llm($app, 'api_key', ''),
            prompt: $app->make(AnthropicEditalPrompt::class),
            timeoutSeconds: (float) $llm($app, 'timeout', 120),
            logger: $app->make(LoggerInterface::class),
        ));
        $this->app->bind(BatchStructuredExtractor::class, fn(Application $app) => new AnthropicBatchExtractor(
            apiKey: (string) $llm($app, 'api_key', ''),
            prompt: $app->make(AnthropicEditalPrompt::class),
            timeoutSeconds: (float) $llm($app, 'timeout', 120),
        ));
        $this->app->bind(BuildLlmRequest::class, fn(Application $app) => new BuildLlmRequest(
            maxInputChars: (int) $llm($app, 'max_input_chars', 200000),
            pdfMaxBytes: (int) $llm($app, 'pdf_max_bytes', 20 * 1024 * 1024),
        ));
        $this->app->bind(LlmSwitch::class, fn(Application $app) => new SettingsLlmSwitch(
            configured: (bool) $llm($app, 'enabled', false),
            apiKey: (string) $llm($app, 'api_key', ''),
        ));
        $this->app->bind(CargoNameJudge::class, fn(Application $app) => new AnthropicCargoNameJudge(
            apiKey: (string) $llm($app, 'api_key', ''),
            model: (string) ($llm($app, 'cargo_model') ?: $llm($app, 'model', 'claude-opus-5-5')),
            timeoutSeconds: (float) $llm($app, 'timeout', 120),
        ));
        $this->app->bind(ReviewCargoNames::class, fn(Application $app) => new ReviewCargoNames(
            judge: $app->make(CargoNameJudge::class),
            switch: $app->make(LlmSwitch::class),
            classifier: $app->make(ConcursoClassifier::class),
            counts: $app->make(CountCache::class),
            clock: $app->make(ClockInterface::class),
            logger: $app->make(LoggerInterface::class),
            dailyLimit: (int) $llm($app, 'cargo_daily_limit', 100),
        ));
        $this->app->bind(LlmControl::class, fn(Application $app) => new LlmControl(
            switch: $app->make(LlmSwitch::class),
            queue: $app->make(LlmQueue::class),
            clock: $app->make(ClockInterface::class),
            dailyLimit: (int) $llm($app, 'daily_limit', 50),
        ));
        $this->app->bind(ExtractWithLlm::class, fn(Application $app) => new ExtractWithLlm(
            extractor: $app->make(StructuredExtractor::class),
            queue: $app->make(LlmQueue::class),
            build: $app->make(BuildLlmRequest::class),
            record: $app->make(RecordLlmExtraction::class),
            clock: $app->make(ClockInterface::class),
            logger: $app->make(LoggerInterface::class),
            enabled: $app->make(LlmSwitch::class)->isOn(),
            dailyLimit: (int) $llm($app, 'daily_limit', 50),
        ));
        $this->app->bind(SubmitLlmBatch::class, fn(Application $app) => new SubmitLlmBatch(
            batches: $app->make(BatchStructuredExtractor::class),
            queue: $app->make(LlmQueue::class),
            build: $app->make(BuildLlmRequest::class),
            clock: $app->make(ClockInterface::class),
            logger: $app->make(LoggerInterface::class),
            enabled: $app->make(LlmSwitch::class)->isOn(),
            dailyLimit: (int) $llm($app, 'daily_limit', 50),
            batchSize: (int) $llm($app, 'batch_size', 20),
        ));

        $this->app->when(CheckSourceHealth::class)->needs('$maxHoursWithoutSuccess')
            ->give(fn(Application $app) => (int) $app->make(Config::class)->get('radar.health.max_hours_without_success', 24));
        $this->app->when(QueueJobScheduler::class)->needs('$documentsEnabled')
            ->give(fn(Application $app) => (bool) $app->make(Config::class)->get('radar.documents.enabled', true));
        // Fila da IA: segue enchendo mesmo com o interruptor do admin desligado (o envio é que para).
        $this->app->when(ProcessDocument::class)->needs('$llmEnabled')
            ->give(fn(Application $app) => (bool) $app->make(Config::class)->get('radar.llm.enabled', false));

        $this->app->bind(ScraperSettings::class, fn(Application $app) => ScraperSettings::fromArray((array) $app->make(Config::class)->get('radar.scraper', [])));
        $this->app->bind(InlabsSettings::class, fn(Application $app) => InlabsSettings::fromArray((array) $app->make(Config::class)->get('radar.inlabs', [])));

        $this->app->bind(RawStore::class, fn(Application $app) => new RawStore((string) $app->make(Config::class)->get('radar.scraper.raw_disk', 'local')));
    }
}
