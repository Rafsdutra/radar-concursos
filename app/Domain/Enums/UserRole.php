<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum UserRole: string
{
    use HasValues;

    case Admin = 'admin';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::User => 'Usuário',
        };
    }
}
