<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Filtering\CriteriaMatchCounter;
use App\Application\Filtering\CriteriaOptions;
use App\Application\Filtering\ListFilterProfiles;
use App\Application\Filtering\ManageFilterProfiles;
use App\Http\Presenters\FilterCriteriaPresenter;
use App\Http\Requests\FilterCriteriaRequest;
use App\Http\Requests\FilterProfileRequest;
use App\Models\FilterProfile;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Perfis de filtro do usuário. Regras de negócio violadas viram flash "error" (bootstrap/app.php). */
class FilterProfileController extends Controller
{
    public function __construct(
        private readonly ManageFilterProfiles $profiles,
        private readonly FilterCriteriaPresenter $presenter,
    ) {}

    public function index(#[CurrentUser] User $user, ListFilterProfiles $listProfiles, CriteriaOptions $options): Response
    {
        $overview = $listProfiles($user);

        return Inertia::render('FilterProfiles/Index', [
            'profiles' => array_map(fn(array $p) => $this->presenter->profile($p['profile'], $p['counts']), $overview->profiles),
            'defaults' => $this->presenter->form($overview->defaults),
            'options' => $options(),
            'municipios' => $overview->municipios,
        ]);
    }

    public function store(FilterProfileRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $this->profiles->create($user, $request->toData());

        return back()->with('success', 'Perfil criado.');
    }

    public function update(FilterProfileRequest $request, #[CurrentUser] User $user, FilterProfile $profile): RedirectResponse
    {
        $this->profiles->update($user, $profile, $request->toData());

        return back()->with('success', 'Perfil salvo.');
    }

    public function destroy(#[CurrentUser] User $user, FilterProfile $profile): RedirectResponse
    {
        $this->profiles->delete($user, $profile);

        return back()->with('success', 'Perfil excluído.');
    }

    /** Prévia: quantos concursos atuais casam com os critérios em edição. */
    public function preview(FilterCriteriaRequest $request, #[CurrentUser] User $user, CriteriaMatchCounter $counter): JsonResponse
    {
        return response()->json($counter($request->criteria(), $user));
    }
}
