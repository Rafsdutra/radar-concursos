<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Formação que o cargo exige (além do nível de escolaridade).
 * Cargo sem formação identificada fica com formacao = null ("a confirmar").
 */
enum Formacao: string
{
    use HasValues;

    /** Qualquer graduação/curso (ex.: Analista Administrativo, Escrivão) ou nível médio sem curso técnico. */
    case QualquerArea = 'qualquer_area';
    /** Tecnologia da Informação. */
    case Ti = 'ti';
    /** Técnico em Enfermagem: área prioritária, no mesmo patamar de TI. */
    case TecnicoEnfermagem = 'tecnico_enfermagem';
    /** Exige formação específica fora das áreas acima (ex.: Médico, Professor, Técnico em Contabilidade). */
    case Especifica = 'especifica';

    public function label(): string
    {
        return match ($this) {
            self::QualquerArea => 'Qualquer área',
            self::Ti => 'TI',
            self::TecnicoEnfermagem => 'Técnico em Enfermagem',
            self::Especifica => 'Formação específica',
        };
    }
}
