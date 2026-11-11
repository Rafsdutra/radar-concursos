<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Concursos\GetConcursoDetail;
use App\Application\Concursos\ListConcursos;
use App\Application\Concursos\ListingFilterOptions;
use App\Domain\Enums\StatusPessoal;
use App\Http\Presenters\ConcursoPresenter;
use App\Http\Presenters\FilterCriteriaPresenter;
use App\Http\Requests\ConcursoIndexRequest;
use App\Http\Requests\ShowConcursoRequest;
use App\Models\Concurso;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class ConcursoController extends Controller
{
    public function __construct(
        private readonly ConcursoPresenter $presenter,
        private readonly FilterCriteriaPresenter $profiles,
    ) {}

    public function index(
        ConcursoIndexRequest $request,
        #[CurrentUser]
        User $user,
        ListConcursos $listConcursos,
        ListingFilterOptions $options,
    ): Response {
        $listing = $listConcursos($user, $request->filters());
        $page = $listing->page;
        $page->withQueryString();

        return Inertia::render('Concursos/Index', [
            'concursos' => $page->through(fn(Concurso $c) => $this->presenter->card($c, $listing->criteria, $listing->trackings->get($c->id))),
            'filters' => $listing->filters,
            'counts' => $listing->counts,
            'profile' => $this->profiles->profileSummary($listing->profile),
            'options' => $options($user, $request->municipioId()),
        ]);
    }

    public function show(
        ShowConcursoRequest $request,
        #[CurrentUser]
        User $user,
        Concurso $concurso,
        GetConcursoDetail $getDetail,
    ): Response {
        $detail = $getDetail($user, $concurso, $request->profileId());

        return Inertia::render('Concursos/Show', [
            'concurso' => $this->presenter->detail($detail->concurso, $detail->criteria, $detail->tracking),
            'profile' => $this->profiles->profileSummary($detail->profile),
            'statusPessoalOptions' => StatusPessoal::options(),
        ]);
    }
}
