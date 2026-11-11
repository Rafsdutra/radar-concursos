<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Canais de entrega. Um canal FCM nativo pode entrar aqui no futuro sem mudar o schema
 * (as colunas de canal são string).
 */
enum NotificationChannel: string
{
    use HasValues;

    case Database = 'database';
    case WebPush = 'webpush';
    case Mail = 'mail';

    public function label(): string
    {
        return match ($this) {
            self::Database => 'No app',
            self::WebPush => 'Push',
            self::Mail => 'E-mail',
        };
    }
}
