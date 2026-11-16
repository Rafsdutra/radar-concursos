<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Authority;

use App\Domain\Enums\DataAuthority;

/**
 * Autoridade registrada por campo (coluna `field_authority`). Campo sem registro vale "fonte":
 * só se guarda o que veio de autoridade maior (edital, revisão manual).
 */
final readonly class AuthorityStamps
{
    /** @param  array<string, DataAuthority>  $stamps */
    private function __construct(private array $stamps) {}

    public static function none(): self
    {
        return new self([]);
    }

    /** @param  array<array-key, mixed>|null  $raw  como está gravado: ['vagas' => 2, ...] */
    public static function fromArray(?array $raw): self
    {
        $stamps = [];
        foreach ($raw ?? [] as $field => $value) {
            $authority = is_numeric($value) ? DataAuthority::tryFrom((int) $value) : null;
            if (is_string($field) && $authority !== null && $authority !== DataAuthority::Fonte) {
                $stamps[$field] = $authority;
            }
        }

        return new self($stamps);
    }

    public function of(string $field): DataAuthority
    {
        return $this->stamps[$field] ?? DataAuthority::Fonte;
    }

    /** A maior autoridade entre os campos (a do registro como um todo). */
    public function highest(): DataAuthority
    {
        $highest = DataAuthority::Fonte;
        foreach ($this->stamps as $authority) {
            if ($authority->isHigherThan($highest)) {
                $highest = $authority;
            }
        }

        return $highest;
    }

    /** Registra que $by definiu o campo; nunca rebaixa um registro maior. */
    public function stamp(string $field, DataAuthority $by): self
    {
        if ($by === DataAuthority::Fonte || ! $by->isHigherThan($this->of($field))) {
            return $this;
        }

        return new self([...$this->stamps, $field => $by]);
    }

    /** @return array<string, int> */
    public function toArray(): array
    {
        return array_map(static fn(DataAuthority $a) => $a->value, $this->stamps);
    }
}
