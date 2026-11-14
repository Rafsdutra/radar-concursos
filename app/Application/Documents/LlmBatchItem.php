<?php

declare(strict_types=1);

namespace App\Application\Documents;

/** Resultado de um documento num lote: a extração, ou o motivo da falha. */
final readonly class LlmBatchItem
{
    public function __construct(
        public int $documentId,
        public ?LlmExtraction $extraction,
        public ?string $error = null,
    ) {}
}
