<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Tracking\UpdateTracking;
use App\Http\Requests\UpdateTrackingRequest;
use App\Models\Concurso;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

/** Acompanhamento pessoal: favorito, status (interessado/inscrito/descartado) e anotações. */
class TrackingController extends Controller
{
    public function update(
        UpdateTrackingRequest $request,
        #[CurrentUser]
        User $user,
        Concurso $concurso,
        UpdateTracking $updateTracking,
    ): RedirectResponse {
        $updateTracking($user, $concurso, $request->changes());

        return back();
    }
}
