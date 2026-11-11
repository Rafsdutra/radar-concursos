<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\InterestCriteriaRepository;
use App\Domain\Filtering\FilterCriteria;
use App\Models\Setting;

/** Critérios globais guardados na tabela settings (com cache, ver Setting). */
final class SettingsInterestCriteriaRepository implements InterestCriteriaRepository
{
    public function get(): FilterCriteria
    {
        return Setting::interestCriteria();
    }

    public function save(FilterCriteria $criteria): void
    {
        Setting::put(Setting::INTEREST_CRITERIA, $criteria->toArray());
    }
}
