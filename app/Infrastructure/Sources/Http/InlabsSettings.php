<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources\Http;

/** Conta do INLabs (config/radar.php → inlabs), só no .env. */
final readonly class InlabsSettings
{
    public function __construct(
        public ?string $email = null,
        public ?string $password = null,
    ) {}

    /** @param  array<string, mixed>  $config */
    public static function fromArray(array $config): self
    {
        $email = $config['email'] ?? null;
        $password = $config['password'] ?? null;

        return new self(
            email: is_string($email) && $email !== '' ? $email : null,
            password: is_string($password) && $password !== '' ? $password : null,
        );
    }

    public function configured(): bool
    {
        return $this->email !== null && $this->password !== null;
    }
}
