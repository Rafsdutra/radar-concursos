<?php

declare(strict_types=1);

namespace App\Application\Collection\DTO;

use Carbon\CarbonImmutable;

final readonly class SourceHealth
{
    public function __construct(
        public bool $ok,
        public string $message,
        public CarbonImmutable $checkedAt,
        public ?int $latencyMs = null,
    ) {}

    public static function ok(string $message = 'OK', ?int $latencyMs = null): self
    {
        return new self(true, $message, CarbonImmutable::now(), $latencyMs);
    }

    public static function fail(string $message): self
    {
        return new self(false, $message, CarbonImmutable::now());
    }
}
