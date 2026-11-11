<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Tracking\UpdateTracking;
use App\Domain\Enums\StatusPessoal;
use App\Models\Concurso;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Acompanhamento pessoal: favorito, status (interessado/inscrito/descartado) e anotações. */
class TrackingController extends Controller
{
    public function update(Request $request, Concurso $concurso, UpdateTracking $updateTracking): RedirectResponse
    {
        /** @var array{favorito?: bool, status_pessoal?: string|null, anotacoes?: string|null} $data */
        $data = $request->validate([
            'favorito' => ['sometimes', 'boolean'],
            'status_pessoal' => ['sometimes', 'nullable', Rule::in(StatusPessoal::values())],
            'anotacoes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $updateTracking($user, $concurso, $data);

        return back();
    }
}
