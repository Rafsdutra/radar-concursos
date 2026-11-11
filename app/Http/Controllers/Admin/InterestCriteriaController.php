<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Contracts\InterestCriteriaRepository;
use App\Application\Filtering\UpdateInterestCriteria;
use App\Http\Controllers\Controller;
use App\Http\Controllers\FilterProfileController;
use App\Http\Requests\FilterCriteriaRules;
use App\Models\Municipio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Critérios globais de interesse: definem cargos.filter_status / concursos.matches_filter,
 * a fila de revisão e o perfil inicial de novos usuários.
 */
class InterestCriteriaController extends Controller
{
    public function __construct(private readonly InterestCriteriaRepository $criteria) {}

    public function edit(): Response
    {
        $criteria = $this->criteria->get();

        return Inertia::render('Admin/Criteria', [
            'criteria' => FilterCriteriaRules::toForm($criteria),
            'options' => FilterProfileController::criteriaOptions(),
            'municipios' => Municipio::query()->whereIn('ibge_id', $criteria->municipios)->get(['ibge_id', 'nome', 'uf']),
        ]);
    }

    public function update(Request $request, UpdateInterestCriteria $updateCriteria): RedirectResponse
    {
        $data = $request->validate(FilterCriteriaRules::rules());

        $updateCriteria(FilterCriteriaRules::toCriteria($data['criteria']));

        return back()->with('success', 'Critérios salvos. A reclassificação dos concursos foi enfileirada.');
    }
}
