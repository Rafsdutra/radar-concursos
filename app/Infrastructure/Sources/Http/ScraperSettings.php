<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Http;

/** Configuração da coleta (config/radar.php → scraper), injetada no cliente HTTP. */
final readonly class ScraperSettings
{
    public function __construct(
        public string $userAgent = 'RadarConcursosBot/1.0',
        public ?string $contact = null,
        public int $minDelayMs = 3000,
        public int $maxDelayMs = 5000,
        public int $timeoutSeconds = 30,
        public int $retries = 3,
    ) {}

    /** @param  array<string, mixed>  $config */
    public static function fromArray(array $config): self
    {
        $contact = $config['contact'] ?? null;

        return new self(
            userAgent: (string) ($config['user_agent'] ?? 'RadarConcursosBot/1.0'),
            contact: is_string($contact) && $contact !== '' ? $contact : null,
            minDelayMs: (int) ($config['min_delay_ms'] ?? 3000),
            maxDelayMs: (int) ($config['max_delay_ms'] ?? 5000),
            timeoutSeconds: (int) ($config['timeout'] ?? 30),
            retries: (int) ($config['retries'] ?? 3),
        );
    }

    public function fullUserAgent(): string
    {
        return $this->contact !== null ? "{$this->userAgent} ({$this->contact})" : $this->userAgent;
    }
}
