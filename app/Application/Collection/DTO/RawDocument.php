<?php

declare(strict_types=1);

namespace App\Application\Collection\DTO;

use App\Domain\Enums\DocumentType;

final readonly class RawDocument
{
    public function __construct(
        public string $url,
        public DocumentType $tipo = DocumentType::Edital,
        public ?string $titulo = null,
    ) {}
}
