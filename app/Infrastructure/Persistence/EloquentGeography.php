<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\Geography;
use App\Application\Geography\MunicipioRef;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Municipio;
use App\Models\Uf;

final class EloquentGeography implements Geography
{
    /** @var array<string, string|null> */
    private array $ufCache = [];

    public function uf(?string $sigla): ?string
    {
        if ($sigla === null || $sigla === '') {
            return null;
        }
        $sigla = mb_strtoupper($sigla);

        return $this->ufCache[$sigla] ??= Uf::query()->whereKey($sigla)->exists() ? $sigla : null;
    }

    public function municipioId(string $nome, string $uf): ?int
    {
        $key = TextNormalizer::normalize($nome);

        $municipio = Municipio::query()->where('uf', $uf)->where('nome_normalizado', $key)->first()
            ?? Municipio::query()
                ->where('uf', $uf)
                ->whereRaw('similarity(nome_normalizado, ?) >= 0.8', [$key])
                ->orderByRaw('similarity(nome_normalizado, ?) desc', [$key])
                ->first();

        return $municipio?->ibge_id;
    }

    public function searchMunicipios(string $term, array $ufs = [], int $limit = 15): array
    {
        $q = TextNormalizer::normalize($term);

        return Municipio::query()
            ->when($ufs !== [], fn($query) => $query->whereIn('uf', $ufs))
            ->where(fn($w) => $w->where('nome_normalizado', 'like', $q . '%')->orWhereRaw('similarity(nome_normalizado, ?) > 0.4', [$q]))
            ->orderByRaw('nome_normalizado like ? desc', [$q . '%'])
            ->orderByRaw('similarity(nome_normalizado, ?) desc', [$q])
            ->limit($limit)
            ->get(['ibge_id', 'nome', 'uf'])
            ->map(fn(Municipio $m) => new MunicipioRef($m->ibge_id, $m->nome, $m->uf))
            ->values()
            ->all();
    }

    public function municipiosByIds(array $ibgeIds): array
    {
        if ($ibgeIds === []) {
            return [];
        }

        return Municipio::query()->whereIn('ibge_id', $ibgeIds)->orderBy('nome')->get(['ibge_id', 'nome', 'uf'])
            ->map(fn(Municipio $m) => new MunicipioRef($m->ibge_id, $m->nome, $m->uf))
            ->values()
            ->all();
    }

    public function ufs(): array
    {
        return Uf::query()->orderByDesc('monitorada')->orderBy('sigla')->get(['sigla', 'nome', 'monitorada'])
            ->map(fn(Uf $u) => ['sigla' => $u->sigla, 'nome' => $u->nome, 'monitorada' => $u->monitorada])
            ->values()
            ->all();
    }

    public function monitoredUfs(): array
    {
        return Uf::query()->where('monitorada', true)->orderBy('sigla')->pluck('sigla')->values()->all();
    }
}
