<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\Filtering\FilterCriteria;
use App\Models\FilterProfile;

/** Critérios e perfis no formato dos formulários (salário em reais). */
final class FilterCriteriaPresenter
{
    /** @return array<string, mixed> */
    public function form(FilterCriteria $criteria): array
    {
        $data = $criteria->toArray();
        $data['salario_minimo'] = $criteria->salarioMinimoCentavos / 100;
        unset($data['salario_minimo_centavos']);

        return $data;
    }

    /** @return array{id: int, nome: string}|null */
    public function profileSummary(?FilterProfile $profile): ?array
    {
        return $profile === null ? null : ['id' => $profile->id, 'nome' => $profile->nome];
    }

    /**
     * @param  array{padrao: int, desconhecido: int}  $counts
     * @return array<string, mixed>
     */
    public function profile(FilterProfile $profile, array $counts): array
    {
        return [
            'id' => $profile->id,
            'nome' => $profile->nome,
            'is_default' => $profile->is_default,
            'notify' => $profile->notify,
            'criteria' => $this->form($profile->filter_criteria),
            'counts' => $counts,
        ];
    }
}
