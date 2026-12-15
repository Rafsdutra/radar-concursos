<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Duplicates;

/** O que importa de um concurso para saber se outro do mesmo órgão é o mesmo certame. */
final readonly class DuplicateProfile
{
    /**
     * @param  string|null  $edital  já normalizado (Fingerprint::normalizeEdital)
     * @param  string|null  $fim  data Y-m-d
     * @param  string|null  $prova  data Y-m-d
     * @param  list<string>  $cargos  nomes normalizados, sem o cargo genérico
     */
    public function __construct(
        public ?string $edital,
        public ?string $fim,
        public ?string $prova,
        public array $cargos,
    ) {}
}
