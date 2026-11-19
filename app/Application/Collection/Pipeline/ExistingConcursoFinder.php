<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Contracts\DuplicateCandidateFinder;
use App\Domain\Concursos\Dedup\DuplicatePolicy;
use App\Domain\Concursos\Dedup\IncomingConcurso;
use App\Domain\Concursos\Fingerprint;
use App\Domain\Enums\SourceType;
use App\Models\Concurso;
use App\Models\Source;
use Carbon\CarbonImmutable;

/**
 * Etapa 2 (deduplicação): mesma fonte+URL → fingerprint com nº de edital → candidatos
 * similares escolhidos pela política de domínio.
 */
final readonly class ExistingConcursoFinder
{
    private const int LOOKBACK_MONTHS = 18;

    public function __construct(
        private DuplicateCandidateFinder $finder,
        private DuplicatePolicy $policy,
    ) {}

    public function find(Source $source, RawConcurso $raw, NormalizedConcurso $n, CarbonImmutable $now): ?Concurso
    {
        $id = $this->finder->linkedTo($source->id, $raw->url);

        if ($id === null && Fingerprint::normalizeEdital($raw->numeroEdital) !== null) {
            $id = $this->finder->byFingerprint($n->fingerprint);
        }

        if ($id === null) {
            $faixaMax = self::faixaMax($raw);
            $best = $this->policy->best(
                new IncomingConcurso(
                    tipo: $n->tipo,
                    numeroEdital: $raw->numeroEdital,
                    inscricaoFim: $raw->inscricaoFim,
                    cargoKeys: $n->cargoKeys,
                    orgaoKey: $n->orgaoKey,
                    exclusiveSourceId: $source->tipo === SourceType::Banca ? $source->id : null,
                    dataProva: $raw->dataProva,
                    salarioFaixaMax: $faixaMax,
                ),
                $this->finder->similar($n->orgaoKey, $n->uf, $now->subMonths(self::LOOKBACK_MONTHS), $raw->dataProva, $faixaMax),
            );
            $id = $best?->concursoId;
        }

        return $id === null ? null : Concurso::query()->find($id);
    }

    /** O teto como o ConcursoMerger grava em `salario_faixa_max`. */
    private static function faixaMax(RawConcurso $raw): ?int
    {
        $faixa = $raw->salarioFaixa;
        if ($faixa === null || $faixa->isUnknown()) {
            return null;
        }

        return $faixa->max ?? $faixa->total ?? $faixa->base;
    }
}
