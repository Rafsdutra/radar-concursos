<?php

declare(strict_types=1);

namespace App\Application\Documents;

final readonly class LlmExtraction
{
    /** @param  array<string, mixed>  $payload  JSON no formato de EditalSchema */
    public function __construct(
        public array $payload,
        public string $provider,
        public ?string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}
}
