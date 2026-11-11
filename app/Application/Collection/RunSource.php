<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Application\Collection\Contracts\AdapterResolver;
use App\Application\Collection\Contracts\ReportsCoverage;
use App\Application\Collection\Contracts\ReportsListingErrors;
use App\Application\Collection\Contracts\SourceAdapter;
use App\Application\Collection\Exceptions\BlockedByBotProtectionException;
use App\Application\Collection\Exceptions\RobotsDisallowedException;
use App\Application\Collection\Exceptions\SkipItemException;
use App\Application\Contracts\JobScheduler;
use App\Application\Contracts\Mutex;
use App\Application\Notifications\AlertSourceFailure;
use App\Domain\Enums\SourceRunStatus;
use App\Models\Source;
use App\Models\SourceRun;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Caso de uso: executar uma fonte (listagem → detalhe → pipeline), item a item.
 *
 * Uma falha num item é registrada e a coleta continua; uma falha na fonte inteira fica
 * registrada no SourceRun e no Source, sem afetar as outras fontes (cada uma roda no seu job).
 * Nunca roda a mesma fonte duas vezes ao mesmo tempo: a segunda execução fica "ignorada".
 */
final readonly class RunSource
{
    private const int MAX_ERRORS_LOGGED = 50;

    private const int LOCK_SECONDS = 7200;

    public function __construct(
        private AdapterResolver $adapters,
        private ProcessCollectedConcurso $processor,
        private ListingChangeGate $gate,
        private SourceHealthTracker $health,
        private Mutex $mutex,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private AlertSourceFailure $alertFailure,
        private JobScheduler $jobs,
    ) {}

    /**
     * Opções: force = baixa o detalhe mesmo se a listagem não mudou; recheck = idem, só para
     * concursos ainda ativos; ufs = restringe UFs; limit = máximo de itens.
     *
     * @param  array{ufs?: list<string>, force?: bool, recheck?: bool, limit?: int|null}  $options
     */
    public function run(Source $source, string $trigger = 'schedule', array $options = []): SourceRun
    {
        return $this->mutex->tryRun("source-run:{$source->id}", self::LOCK_SECONDS, fn() => $this->execute($source, $trigger, $options))
            ?? $this->skipped($source, $trigger);
    }

    /** @param  array{ufs?: list<string>, force?: bool, recheck?: bool, limit?: int|null}  $options */
    private function execute(Source $source, string $trigger, array $options): SourceRun
    {
        $now = $this->now();
        $run = SourceRun::query()->create([
            'source_id' => $source->id, 'trigger' => $trigger, 'status' => SourceRunStatus::Running, 'started_at' => $now,
            'errors' => [], 'items_read' => 0, 'items_new' => 0, 'items_updated' => 0, 'items_skipped' => 0, 'errors_count' => 0,
        ]);
        $started = microtime(true);
        $context = ['source' => $source->slug, 'source_run_id' => $run->id];
        $this->logger->info('source.run.start', [...$context, 'trigger' => $trigger, 'options' => $options]);

        $errors = [];
        $fatal = null;
        $disableReason = null;

        try {
            $adapter = $this->adapters->for($source, ['ufs' => $options['ufs'] ?? []]);
            $this->collect($adapter, $source, $run, $options, $errors, $context);
        } catch (RobotsDisallowedException|BlockedByBotProtectionException $e) {
            // Não tentamos contornar: a fonte é desativada com o motivo.
            $fatal = $e;
            $disableReason = $e->getMessage();
        } catch (Throwable $e) {
            $fatal = $e;
        }

        if ($fatal !== null) {
            $errors[] = ['message' => mb_substr($fatal->getMessage(), 0, 500), 'url' => null, 'at' => $this->now()->toIso8601String()];
            $this->logger->error('source.run.failed', [...$context, 'error' => $fatal->getMessage(), 'exception' => $fatal::class]);
        }

        $run->fill([
            'status' => $this->health->finalStatus($run, $fatal, $source),
            'finished_at' => $this->now(),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'errors' => $errors,
        ])->save();

        $this->health->update($source, $run, $fatal?->getMessage() ?? ($errors[0]['message'] ?? null), $disableReason, $this->now());
        ($this->alertFailure)($source, $run, $disableReason);
        if ($run->items_new > 0 || $run->items_updated > 0) {
            // Alerta logo após a coleta, sem esperar o próximo ciclo do agendador.
            $this->jobs->dispatchAlerts();
            // Editais citados pelos itens novos/atualizados.
            $this->jobs->processPendingDocuments();
        }

        $this->logger->info('source.run.finish', [...$context,
            'status' => $run->status->value, 'read' => $run->items_read, 'new' => $run->items_new,
            'updated' => $run->items_updated, 'skipped' => $run->items_skipped, 'errors' => $run->errors_count,
            'duration_ms' => $run->duration_ms,
        ]);

        return $run;
    }

    /**
     * @param  array{ufs?: list<string>, force?: bool, recheck?: bool, limit?: int|null}  $options
     * @param  list<array{message: string, url: string|null, at: string}>  $errors
     * @param  array<string, mixed>  $context
     */
    private function collect(SourceAdapter $adapter, Source $source, SourceRun $run, array $options, array &$errors, array $context): void
    {
        $limit = $options['limit'] ?? null;

        foreach ($adapter->fetchListing() as $item) {
            if ($limit !== null && $run->items_read >= $limit) {
                break;
            }
            $run->items_read++;

            try {
                $hash = $item->listingHash();
                if ($this->gate->shouldSkip($source, $item->url, $hash, $options, $this->now())) {
                    $run->items_skipped++;

                    continue;
                }

                $result = $this->processor->process($adapter->fetchDetail($item), $source, $hash);
                if ($result->created) {
                    $run->items_new++;
                } elseif ($result->changed) {
                    $run->items_updated++;
                }
            } catch (SkipItemException) {
                $run->items_skipped++;
            } catch (RobotsDisallowedException|BlockedByBotProtectionException $e) {
                throw $e;
            } catch (Throwable $e) {
                $run->errors_count++;
                if (count($errors) < self::MAX_ERRORS_LOGGED) {
                    $errors[] = ['message' => mb_substr($e->getMessage(), 0, 500), 'url' => $item->url, 'at' => $this->now()->toIso8601String()];
                }
                $this->logger->warning('source.item.error', [...$context, 'url' => $item->url, 'error' => $e->getMessage(), 'exception' => $e::class]);
            }

            if ($run->items_read % 10 === 0) {
                $run->cursor = ['last_url' => $item->url];
                $run->errors = $errors;
                $run->save();
            }
        }

        if ($adapter instanceof ReportsListingErrors) {
            foreach ($adapter->listingErrors() as $e) {
                $run->errors_count++;
                $errors[] = [...$e, 'at' => $this->now()->toIso8601String()];
                $this->logger->warning('source.listing.error', [...$context, ...$e]);
            }
        }

        if ($adapter instanceof ReportsCoverage) {
            $this->health->addCoverage($source, $adapter->coverage());
        }
    }

    private function skipped(Source $source, string $trigger): SourceRun
    {
        $now = $this->now();

        return SourceRun::query()->create([
            'source_id' => $source->id,
            'trigger' => $trigger,
            'status' => SourceRunStatus::Skipped,
            'started_at' => $now,
            'finished_at' => $now,
            'duration_ms' => 0,
            'errors' => [['message' => 'Outra execução desta fonte já está em andamento', 'url' => null, 'at' => $now->toIso8601String()]],
        ]);
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->clock->now());
    }
}
