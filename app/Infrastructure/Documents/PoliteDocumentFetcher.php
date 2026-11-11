<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use App\Application\Collection\Exceptions\SourceException;
use App\Application\Contracts\DocumentFetcher;
use App\Application\Documents\FetchedDocument;
use App\Infrastructure\Sources\Http\PoliteHttpClient;

/** Download de editais pelo mesmo cliente educado da coleta (robots.txt, rate limit, ETag). */
final readonly class PoliteDocumentFetcher implements DocumentFetcher
{
    private const int MAX_BYTES = 40 * 1024 * 1024;

    public function __construct(private PoliteHttpClient $http) {}

    public function fetch(string $url): FetchedDocument
    {
        $result = $this->http->get($url);
        $size = strlen($result->body);
        if ($size > self::MAX_BYTES) {
            throw new SourceException('Documento grande demais (' . round($size / 1048576) . ' MB).');
        }

        return new FetchedDocument(
            url: $result->url,
            hash: $result->hash,
            path: (string) $result->path,
            mime: $result->contentType,
            size: $size,
            notModified: $result->notModified,
        );
    }
}
