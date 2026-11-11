<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum DocumentType: string
{
    use HasValues;

    case Edital = 'edital';
    case Retificacao = 'retificacao';
    case Anexo = 'anexo';
    case Resultado = 'resultado';
    case Homologacao = 'homologacao';
    case Outro = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::Edital => 'Edital',
            self::Retificacao => 'Retificação',
            self::Anexo => 'Anexo',
            self::Resultado => 'Resultado',
            self::Homologacao => 'Homologação',
            self::Outro => 'Outro',
        };
    }
}
