<?php

declare(strict_types=1);

namespace App\Application\Documents;

/** Documento baixado e guardado no armazenamento bruto (endereçado por hash). */
final readonly class FetchedDocument
{
    public function __construct(
        public string $url,
        public string $hash,
        public string $path,
        public ?string $mime,
        public int $size,
        public bool $notModified = false,
    ) {}

    public function isPdf(): bool
    {
        return str_contains(mb_strtolower((string) $this->mime), 'pdf') || str_ends_with($this->path, '.pdf');
    }
}
