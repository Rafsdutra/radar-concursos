<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Filtering\CriteriaOptions;
use App\Application\Filtering\GetInterestCriteria;
use App\Application\Filtering\UpdateInterestCriteria;
use App\Http\Controllers\Controller;
use App\Http\Presenters\FilterCriteriaPresenter;
use App\Http\Requests\FilterCriteriaRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Critérios globais de interesse: definem cargos.filter_status / concursos.matches_filter,
 * a fila de revisão e o perfil inicial de novos usuários.
 */
class InterestCriteriaController extends Controller
{
    public function edit(GetInterestCriteria $getCriteria, CriteriaOptions $options, FilterCriteriaPresenter $presenter): Response
    {
        ['criteria' => $criteria, 'municipios' => $municipios] = $getCriteria();

        return Inertia::render('Admin/Criteria', [
            'criteria' => $presenter->form($criteria),
            'options' => $options(),
            'municipios' => $municipios,
        ]);
    }

    public function update(FilterCriteriaRequest $request, UpdateInterestCriteria $updateCriteria): RedirectResponse
    {
        $updateCriteria($request->criteria());

        return back()->with('success', 'Critérios salvos. A reclassificação dos concursos foi enfileirada.');
    }
}
