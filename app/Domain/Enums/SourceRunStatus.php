<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum SourceRunStatus: string
{
    use HasValues;

    case Running = 'running';
    case Success = 'success';
    case Partial = 'partial';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Em execução',
            self::Success => 'Sucesso',
            self::Partial => 'Parcial',
            self::Failed => 'Falhou',
            self::Skipped => 'Ignorada',
        };
    }
}
