<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\Geography;
use App\Domain\Normalization\TextNormalizer;
use App\Models\Municipio;
use App\Models\Uf;

final class EloquentGeography implements Geography
{
    /** @var array<string, string|null> */
    private array $ufs = [];

    public function uf(?string $sigla): ?string
    {
        if ($sigla === null || $sigla === '') {
            return null;
        }
        $sigla = mb_strtoupper($sigla);

        return $this->ufs[$sigla] ??= Uf::query()->whereKey($sigla)->exists() ? $sigla : null;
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
}
