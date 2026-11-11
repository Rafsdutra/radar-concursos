<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum Poder: string
{
    use HasValues;

    case Executivo = 'executivo';
    case Legislativo = 'legislativo';
    case Judiciario = 'judiciario';
    case MinisterioPublico = 'ministerio_publico';
    case DefensoriaPublica = 'defensoria_publica';
    case TribunalDeContas = 'tribunal_de_contas';
    case Outro = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::Executivo => 'Executivo',
            self::Legislativo => 'Legislativo',
            self::Judiciario => 'Judiciário',
            self::MinisterioPublico => 'Ministério Público',
            self::DefensoriaPublica => 'Defensoria Pública',
            self::TribunalDeContas => 'Tribunal de Contas',
            self::Outro => 'Outro',
        };
    }
}
