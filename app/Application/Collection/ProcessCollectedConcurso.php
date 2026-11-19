<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\Pipeline\CargoSynchronizer;
use App\Application\Collection\Pipeline\ConcursoMerger;
use App\Application\Collection\Pipeline\ConcursoNormalizer;
use App\Application\Collection\Pipeline\ExistingConcursoFinder;
use App\Application\Collection\Pipeline\ProvenanceRecorder;
use App\Application\Concursos\ChangeRecorder;
use App\Application\Concursos\ConcursoClassifier;
use App\Application\Contracts\BancaCatalog;
use App\Application\Contracts\CountCache;
use App\Application\Contracts\TransactionRunner;
use App\Domain\Concursos\Authority\NewsOrder;
use App\Domain\Concursos\Bancas\BancaMatcher;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\DataAuthority;
use App\Domain\Enums\SourceType;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Caso de uso: incorporar um concurso coletado.
 *
 * normalização → deduplicação → merge → cargos → classificação/filtro → procedência
 * → detecção de mudanças (eventos) → versão. Tudo numa transação serializada por órgão.
 */
final readonly class ProcessCollectedConcurso
{
    public function __construct(
        private ConcursoNormalizer $normalizer,
        private ExistingConcursoFinder $existing,
        private ConcursoMerger $merger,
        private CargoSynchronizer $cargos,
        private ConcursoClassifier $classifier,
        private ProvenanceRecorder $provenance,
        private ChangeRecorder $changes,
        private BancaCatalog $bancas,
        private BancaMatcher $bancaMatcher,
        private TransactionRunner $transactions,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private CountCache $counts,
    ) {}

    /**
     * @param  DataAuthority  $authority  edital/revisão não são sobrescritos por fontes de autoridade menor
     * @param  Concurso|null  $target  concurso já conhecido (ex.: documento de um concurso): pula a deduplicação
     */
    public function process(
        RawConcurso $raw,
        Source $source,
        ?string $listingHash = null,
        ?CarbonImmutable $today = null,
        DataAuthority $authority = DataAuthority::Fonte,
        ?Concurso $target = null,
    ): ProcessResult {
        $now = CarbonImmutable::instance($this->clock->now());
        if ($today !== null) {
            $now = $today->setTimeFrom($now);
        }
        $normalized = $this->normalizer->normalize($raw, $now->startOfDay());

        return $this->transactions->run(function () use ($raw, $source, $listingHash, $now, $normalized, $authority, $target): ProcessResult {
            $existing = $target?->fresh() ?? $this->existing->find($source, $raw, $normalized, $now);
            $before = $existing !== null ? $this->changes->snapshot($existing) : null;
            $created = $existing === null;

            $concurso = $existing ?? $this->merger->build($raw, $normalized, $now);
            $banca = $this->bancaMatcher->match(
                implode(' ', array_filter([$raw->titulo, $raw->resumo, $raw->texto, $raw->bancaNome])),
                $raw->links,
                $this->bancas->active(),
            );
            // Notícia mais antiga que a mais recente já incorporada: só preenche o que está vazio
            // (senão duas notícias da mesma fonte se desfazem a cada reverificação).
            $latestNews = $concurso->latest_news_at === null ? null : CarbonImmutable::instance($concurso->latest_news_at);
            $stale = NewsOrder::isStale($authority, $raw->publishedAt, $latestNews);
            $this->merger->merge($concurso, $raw, $normalized, $banca?->id, $now, $authority, $stale);
            $concurso->latest_news_at = NewsOrder::latest($authority, $raw->publishedAt, $latestNews);
            $concurso->save();

            if (! $stale) {
                $this->cargos->sync($concurso, $raw, $authority);
            }
            $concurso->unsetRelation('cargos');
            $this->classifier->classify($concurso);
            $concurso->save();

            $provenance = $this->provenance->record($concurso, $raw, $source, $listingHash, $now);

            $extra = [];
            if ($created) {
                $extra[] = new DetectedChange(ConcursoEventType::Descoberto, ['titulo' => $concurso->titulo, 'fonte' => $source->slug, 'url' => $raw->url]);
            } else {
                // Documento (edital) não é "nova fonte" na linha do tempo.
                if ($provenance->isNewLink && $source->tipo !== SourceType::Documento) {
                    $extra[] = new DetectedChange(ConcursoEventType::NovaFonte, ['fonte' => $source->slug, 'url' => $raw->url]);
                }
                if ($raw->retificacao && ($provenance->isNewLink || $provenance->rawChanged)) {
                    $extra[] = new DetectedChange(ConcursoEventType::Retificacao, ['titulo' => $raw->titulo, 'url' => $raw->url]);
                }
            }

            $recorded = $this->changes->record($concurso, $before, $now, $source->id, $extra);

            if ($recorded->events !== []) {
                $this->logger->info('concurso.eventos', [
                    'concurso_id' => $concurso->id,
                    'fonte' => $source->slug,
                    'eventos' => array_map(static fn(ConcursoEvent $e) => $e->type->value, $recorded->events),
                ]);
            }

            $changed = $created || $recorded->events !== [] || $recorded->versioned;
            if ($changed) {
                $this->counts->bump(CountCache::CONCURSOS);
            }

            return new ProcessResult($concurso, $created, $changed, $recorded->events);
        }, $normalized->lockKey());
    }
}
