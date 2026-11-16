<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Authority;

/** Campos que mudam (campo => valor novo) e a autoridade resultante. */
final readonly class FieldMergeResult
{
    /** @param  array<string, mixed>  $changes */
    public function __construct(
        public array $changes,
        public AuthorityStamps $stamps,
    ) {}
}
