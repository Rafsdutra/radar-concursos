<?php

declare(strict_types=1);

namespace App\Domain\Filtering;

enum FilterResult: string
{
    /** Passou em todos os critérios. */
    case Match = 'match';
    /** Passou no que se sabe, mas o salário ou a formação exigida não foram identificados (aba "a confirmar"). */
    case AConfirmar = 'a_confirmar';
    case NoMatch = 'no_match';
}
