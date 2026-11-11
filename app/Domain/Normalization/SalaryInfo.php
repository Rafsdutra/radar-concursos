<?php

declare(strict_types=1);

namespace App\Domain\Normalization;

/**
 * Resultado da interpretação de um texto de remuneração. Valores em centavos.
 */
final readonly class SalaryInfo
{
    public function __construct(
        public ?int $base = null,
        public ?int $total = null,
        public ?int $min = null,
        public ?int $max = null,
        public ?string $text = null,
    ) {}

    public static function unknown(?string $text = null): self
    {
        return new self(text: $text);
    }

    public function isUnknown(): bool
    {
        return $this->base === null && $this->total === null && $this->min === null && $this->max === null;
    }

    public function isRange(): bool
    {
        return $this->min !== null || $this->max !== null;
    }

    /** Maior valor conhecido (para ordenação). */
    public function highest(): ?int
    {
        $values = array_filter([$this->base, $this->total, $this->min, $this->max], static fn(?int $v) => $v !== null);

        return $values === [] ? null : max($values);
    }
}
