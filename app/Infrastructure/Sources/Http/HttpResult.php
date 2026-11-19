<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Http;

final readonly class HttpResult
{
    public function __construct(
        public string $url,
        public int $status,
        public string $body,
        public ?string $contentType,
        public string $hash,
        public ?string $path,
        public bool $notModified = false,
        /** @var array<string, string> */
        public array $cookies = [],
    ) {}

    /** @return array<mixed> */
    public function json(): array
    {
        $data = json_decode($this->body, true);

        return is_array($data) ? $data : [];
    }
}
