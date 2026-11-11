<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\DTO\RawDocument;
use App\Domain\Enums\DocumentType;
use App\Models\Concurso;
use App\Models\ConcursoSource;
use App\Models\Document;
use App\Models\Source;
use Carbon\CarbonImmutable;

/** Etapa 5: registra de onde veio a informação (fonte, conteúdo bruto) e os documentos citados. */
final class ProvenanceRecorder
{
    public function record(Concurso $concurso, RawConcurso $raw, Source $source, ?string $listingHash, CarbonImmutable $now): Provenance
    {
        $link = ConcursoSource::query()->firstOrNew(['source_id' => $source->id, 'url' => $raw->url]);
        $isNew = ! $link->exists;
        $rawChanged = $link->raw_hash !== null && $raw->rawHash !== null && $link->raw_hash !== $raw->rawHash;

        $link->fill([
            'concurso_id' => $concurso->id,
            'external_id' => $raw->externalId,
            'title' => mb_substr($raw->titulo, 0, 255),
            'raw_hash' => $raw->rawHash ?? $link->raw_hash,
            'raw_path' => $raw->rawPath ?? $link->raw_path,
            'listing_hash' => $listingHash ?? $link->listing_hash,
            'last_seen_at' => $now,
        ]);
        if ($isNew) {
            $link->first_seen_at = $now;
        }
        $link->save();

        $this->documents($concurso, $raw);

        return new Provenance($isNew, $rawChanged);
    }

    private function documents(Concurso $concurso, RawConcurso $raw): void
    {
        $docs = $raw->documents;
        if ($raw->urlEdital !== null) {
            $docs[] = new RawDocument($raw->urlEdital, $raw->retificacao ? DocumentType::Retificacao : DocumentType::Edital);
        }

        foreach ($docs as $doc) {
            Document::query()->firstOrCreate(
                ['concurso_id' => $concurso->id, 'url' => $doc->url],
                ['tipo' => $doc->tipo, 'titulo' => $doc->titulo !== null ? mb_substr($doc->titulo, 0, 255) : null],
            );
        }
    }
}
