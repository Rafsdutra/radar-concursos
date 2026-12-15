<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Concursos\DismissDuplicatePair;
use App\Application\Concursos\FindDuplicateConcursos;
use App\Application\Concursos\MergeConcursos;
use App\Http\Controllers\Controller;
use App\Http\Presenters\DuplicatePresenter;
use App\Http\Requests\DismissDuplicateRequest;
use App\Http\Requests\MergeDuplicateRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Duplicados: pares de concursos que parecem o mesmo certame, para juntar ou descartar. */
class DuplicateController extends Controller
{
    public function index(FindDuplicateConcursos $find, DuplicatePresenter $presenter): Response
    {
        return Inertia::render('Admin/Duplicates/Index', [
            'pairs' => array_map($presenter->pair(...), $find()),
            'tipos' => $presenter->tipos(),
        ]);
    }

    public function merge(MergeDuplicateRequest $request, MergeConcursos $merge): RedirectResponse
    {
        $merge($request->keepId(), $request->absorbId(), $request->tipo());

        return back()->with('success', "#{$request->absorbId()} juntado em #{$request->keepId()}.");
    }

    public function dismiss(DismissDuplicateRequest $request, #[CurrentUser] User $user, DismissDuplicatePair $dismiss): RedirectResponse
    {
        $dismiss($request->a(), $request->b(), $user->id);

        return back()->with('success', 'Par marcado como concursos diferentes.');
    }
}
