<?php

declare(strict_types=1);

namespace App\Application\Documents;

final readonly class ExtractedText
{
    public function __construct(
        public string $text,
        /** pdftotext | pdfparser | html */
        public string $extractor,
        public ?int $pages = null,
    ) {}

    /** PDF escaneado (imagem) costuma render quase nenhum texto. */
    public function isEmpty(): bool
    {
        return mb_strlen(trim($this->text)) < 200;
    }
}
