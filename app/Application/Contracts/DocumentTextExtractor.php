<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Documents\ExtractedText;
use App\Application\Documents\FetchedDocument;

/** Porta: texto de um documento baixado (pdftotext com fallback; HTML vira texto). */
interface DocumentTextExtractor
{
    public function extract(FetchedDocument $document): ExtractedText;
}
