<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Domain\Filtering\FilterCriteria;

/** Dados de entrada para criar/editar um perfil de filtro. */
final readonly class FilterProfileData
{
    public function __construct(
        public string $nome,
        public bool $notify,
        public bool $isDefault,
        public FilterCriteria $criteria,
    ) {}
}
