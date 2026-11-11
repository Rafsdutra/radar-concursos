<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum NotificationFrequency: string
{
    use HasValues;

    case Imediato = 'imediato';
    case DigestDiario = 'digest_diario';

    public function label(): string
    {
        return match ($this) {
            self::Imediato => 'Na hora',
            self::DigestDiario => 'Resumo diário',
        };
    }
}
