<?php

declare(strict_types=1);

namespace App\Application\Collection\Pipeline;

final readonly class Provenance
{
    public function __construct(
        /** Primeira vez que esta URL desta fonte aparece para o concurso */
        public bool $isNewLink,
        /** O conteúdo bruto da página mudou desde a última coleta */
        public bool $rawChanged,
    ) {}
}
