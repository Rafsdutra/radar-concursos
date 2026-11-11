<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Normalization\TextNormalizer;
use App\Models\Municipio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Autocomplete de municípios (só UFs com municípios semeados). */
class MunicipioSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:60'],
            'uf' => ['nullable', 'array'],
            'uf.*' => ['string', 'size:2'],
        ]);
        $q = TextNormalizer::normalize($data['q']);

        $results = Municipio::query()
            ->when(! empty($data['uf']), fn($query) => $query->whereIn('uf', array_map('mb_strtoupper', $data['uf'])))
            ->where(fn($w) => $w->where('nome_normalizado', 'like', $q . '%')->orWhereRaw('similarity(nome_normalizado, ?) > 0.4', [$q]))
            ->orderByRaw('nome_normalizado like ? desc', [$q . '%'])
            ->orderByRaw('similarity(nome_normalizado, ?) desc', [$q])
            ->limit(15)
            ->get(['ibge_id', 'nome', 'uf']);

        return response()->json($results);
    }
}
