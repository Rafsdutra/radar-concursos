<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Collection\Exceptions\SourceException;
use App\Application\Documents\FetchedDocument;

/** Porta: baixa um documento (edital/retificação) respeitando robots.txt e rate limit. */
interface DocumentFetcher
{
    /** @throws SourceException (inclui robots.txt e anti-bot) */
    public function fetch(string $url): FetchedDocument;
}
