<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Dashboard\GetDashboard;
use App\Http\Presenters\ConcursoPresenter;
use App\Http\Presenters\FilterCriteriaPresenter;
use App\Models\Concurso;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

/** Início: números do perfil padrão, prazos da semana, favoritos e mapa por UF. */
class DashboardController extends Controller
{
    public function __invoke(
        #[CurrentUser]
        User $user,
        GetDashboard $getDashboard,
        ConcursoPresenter $presenter,
        FilterCriteriaPresenter $profiles,
    ): Response {
        $data = $getDashboard($user);
        $card = fn(Concurso $c) => $presenter->card($c, $data->criteria, $data->trackings->get($c->id));

        return Inertia::render('Dashboard', [
            'profile' => $profiles->profileSummary($data->profile),
            'stats' => $data->stats,
            'prazos' => $data->prazos->map($card)->values(),
            'favoritos' => $data->favoritos->map($card)->values(),
            'porUf' => $data->porUf,
        ]);
    }
}
