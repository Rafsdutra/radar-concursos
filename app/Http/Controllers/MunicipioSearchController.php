<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Geography\SearchMunicipios;
use App\Http\Requests\MunicipioSearchRequest;
use Illuminate\Http\JsonResponse;

/** Autocomplete de municípios. */
class MunicipioSearchController extends Controller
{
    public function __invoke(MunicipioSearchRequest $request, SearchMunicipios $search): JsonResponse
    {
        return response()->json($search($request->term(), $request->ufs()));
    }
}
