<?php

declare(strict_types=1);

namespace App\Application\Concursos;

use App\Domain\Concursos\Changes\ChangeDetector;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\ConcursoVersion;
use Carbon\CarbonImmutable;

/**
 * Persiste o resultado da detecção de mudanças: um ConcursoEvent por mudança e uma nova
 * versão (snapshot) quando o estado relevante mudou. Usado pela coleta e pelas transições
 * de status por data.
 */
final readonly class ChangeRecorder
{
    public function __construct(
        private ChangeDetector $detector,
        private ConcursoSnapshotter $snapshotter,
    ) {}

    /** @return array<string, mixed> */
    public function snapshot(Concurso $concurso): array
    {
        return $this->snapshotter->snapshot($concurso);
    }

    /**
     * @param  array<string, mixed>|null  $before  snapshot anterior (null = concurso novo, sem diff)
     * @param  list<DetectedChange>  $extra  mudanças conhecidas pelo chamador (descoberta, nova fonte...)
     */
    public function record(Concurso $concurso, ?array $before, CarbonImmutable $now, ?int $sourceId = null, array $extra = []): RecordedChanges
    {
        $after = $this->snapshotter->snapshot($concurso);
        $changes = [...($before === null ? [] : $this->detector->diff($before, $after)), ...$extra];

        $events = array_map(fn(DetectedChange $change) => ConcursoEvent::query()->create([
            'concurso_id' => $concurso->id,
            'type' => $change->type,
            'payload' => $change->payload,
            'source_id' => $sourceId,
            'occurred_at' => $now,
        ]), $changes);

        $hash = $this->detector->hash($after);
        $last = ConcursoVersion::query()->where('concurso_id', $concurso->id)->orderByDesc('version')->first();
        $versioned = $last === null || $last->hash !== $hash;
        if ($versioned) {
            ConcursoVersion::query()->create([
                'concurso_id' => $concurso->id,
                'version' => $last === null ? 1 : $last->version + 1,
                'snapshot' => $after,
                'hash' => $hash,
                'source_id' => $sourceId,
            ]);
        }

        return new RecordedChanges($events, $versioned);
    }
}
