<?php

declare(strict_types=1);

namespace App\Application\Collection;

use App\Models\Concurso;
use App\Models\ConcursoSource;
use App\Models\Source;
use Carbon\CarbonImmutable;

/**
 * Decide se o detalhe de um item precisa ser baixado de novo: se a linha da listagem não
 * mudou desde a última coleta, pula (é o que torna o backfill retomável e as coletas baratas).
 */
final class ListingChangeGate
{
    /** @param  array{force?: bool, recheck?: bool}  $options */
    public function shouldSkip(Source $source, string $url, string $listingHash, array $options, CarbonImmutable $now): bool
    {
        if ($options['force'] ?? false) {
            return false;
        }

        $link = ConcursoSource::query()->where('source_id', $source->id)->where('url', $url)->first();
        if ($link === null || $link->listing_hash !== $listingHash) {
            return false;
        }

        // Reverificação diária: concursos ainda ativos são baixados de novo mesmo sem mudança na listagem.
        if ($options['recheck'] ?? false) {
            $concurso = Concurso::query()->find($link->concurso_id);
            if ($concurso !== null && $concurso->status->isActive()) {
                return false;
            }
        }

        $link->forceFill(['last_seen_at' => $now])->save();

        return true;
    }
}
