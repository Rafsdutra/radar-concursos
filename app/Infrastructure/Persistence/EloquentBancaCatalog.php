<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\BancaCatalog;
use App\Domain\Concursos\Bancas\BancaCandidate;
use App\Models\Banca;

final class EloquentBancaCatalog implements BancaCatalog
{
    /** @var list<BancaCandidate>|null cache por instância (a lista muda raramente) */
    private ?array $cache = null;

    public function active(): array
    {
        return $this->cache ??= Banca::query()->where('ativa', true)->get()
            ->map(fn(Banca $b) => new BancaCandidate($b->id, $b->nome, $b->sigla, $b->site, $b->aliases))
            ->values()
            ->all();
    }
}
