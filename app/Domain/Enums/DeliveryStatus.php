<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Situação de uma entrega (usuário × referência × canal). */
enum DeliveryStatus: string
{
    use HasValues;

    case Pending = 'pending';
    /** E-mail que sai no resumo diário. */
    case QueuedDigest = 'queued_digest';
    /** Push adiado pelo horário de silêncio. */
    case Deferred = 'deferred';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Nada a fazer (ex.: push sem dispositivo registrado). */
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::QueuedDigest => 'No resumo diário',
            self::Deferred => 'Adiado (silêncio)',
            self::Sent => 'Enviado',
            self::Failed => 'Falhou',
            self::Skipped => 'Ignorado',
        };
    }
}
