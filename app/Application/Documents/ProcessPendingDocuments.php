<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Contracts\Mutex;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DocumentType;
use App\Models\Document;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * Processa editais/retificações pendentes em lotes (um worker por vez: o download passa pelo
 * rate limit por domínio). `recheck` volta para a fila os editais de concursos ainda ativos,
 * para detectar documentos substituídos (o download é condicional: ETag/Last-Modified).
 */
final readonly class ProcessPendingDocuments
{
    public function __construct(
        private ProcessDocument $process,
        private Mutex $mutex,
        private ClockInterface $clock,
    ) {}

    /** @return array<string, int>|null contagem por resultado; null se outro processo já está rodando */
    public function __invoke(int $limit = 20): ?array
    {
        return $this->mutex->tryRun('documents:process', 1800, function () use ($limit): array {
            $counts = [];
            $docs = Document::query()
                ->where('status', 'pending')
                ->whereIn('tipo', [DocumentType::Edital->value, DocumentType::Retificacao->value])
                ->whereNotNull('concurso_id')
                ->where('attempts', '<', ProcessDocument::MAX_ATTEMPTS)
                ->orderBy('attempts')->orderBy('id')
                ->limit($limit)
                ->get();

            foreach ($docs as $doc) {
                $result = ($this->process)($doc);
                $counts[$result] = ($counts[$result] ?? 0) + 1;
            }

            return $counts;
        });
    }

    /** Recoloca na fila os documentos de concursos ativos processados há mais de N dias. */
    public function recheck(int $olderThanDays = 7): int
    {
        $cutoff = CarbonImmutable::instance($this->clock->now())->subDays($olderThanDays);
        $active = [
            ConcursoStatus::Previsto, ConcursoStatus::Autorizado, ConcursoStatus::BancaDefinida,
            ConcursoStatus::EditalPublicado, ConcursoStatus::InscricoesAbertas, ConcursoStatus::InscricoesEncerradas,
        ];

        return Document::query()
            ->where('status', 'processed')
            ->where('fetched_at', '<', $cutoff)
            ->whereHas('concurso', fn($q) => $q->whereIn('status', array_map(static fn(ConcursoStatus $s) => $s->value, $active)))
            ->update(['status' => 'pending', 'attempts' => 0]);
    }
}
