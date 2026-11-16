<?php

declare(strict_types=1);

namespace App\Domain\Concursos\Cargos;

/** Cargo genérico: o concurso existe, mas a fonte não listou os cargos. */
final class GenericCargo
{
    public const string NAME = 'Vários cargos';

    /** Nome normalizado (TextNormalizer). */
    public const string KEY = 'varios cargos';
}
