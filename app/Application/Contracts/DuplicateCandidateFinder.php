<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Concursos\Dedup\DuplicateCandidate;
use Carbon\CarbonImmutable;

/** Porta: busca, na persistência, concursos que podem ser o mesmo que chegou. */
interface DuplicateCandidateFinder
{
    /** Concurso já vinculado a esta URL desta fonte. */
    public function linkedTo(int $sourceId, string $url): ?int;

    public function byFingerprint(string $fingerprint): ?int;

    /**
     * Concursos do mesmo órgão (por similaridade do nome normalizado), mesma UF, ainda
     * não homologados/cancelados e descobertos a partir de $since.
     *
     * @return list<DuplicateCandidate>
     */
    public function similar(string $orgaoKey, ?string $uf, CarbonImmutable $since): array;
}
