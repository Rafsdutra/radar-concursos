<?php

declare(strict_types=1);

use App\Domain\Concursos\Authority\NewsOrder;
use App\Domain\Enums\DataAuthority as A;
use Carbon\CarbonImmutable as D;

mutates(NewsOrder::class);

it('notícia anterior à mais recente já incorporada é velha; o resto não', function (A $by, ?string $publicada, ?string $maisRecente, bool $velha) {
    expect(NewsOrder::isStale($by, $publicada ? D::parse($publicada) : null, $maisRecente ? D::parse($maisRecente) : null))->toBe($velha);
})->with([
    'mais antiga' => [A::Fonte, '2026-08-05', '2026-11-12', true],
    'mesma data' => [A::Fonte, '2026-11-12', '2026-11-12', false],
    'mais nova' => [A::Fonte, '2026-11-20', '2026-11-12', false],
    'sem data de publicação' => [A::Fonte, null, '2026-11-12', false],
    'primeira notícia' => [A::Fonte, '2026-08-05', null, false],
    'edital não entra na regra' => [A::Edital, '2026-08-05', '2026-11-12', false],
]);

it('guarda a data da notícia mais recente', function (A $by, ?string $publicada, ?string $maisRecente, ?string $esperado) {
    $latest = NewsOrder::latest($by, $publicada ? D::parse($publicada) : null, $maisRecente ? D::parse($maisRecente) : null);

    expect($latest?->toDateString())->toBe($esperado);
})->with([
    [A::Fonte, '2026-11-20', '2026-11-12', '2026-11-20'],
    [A::Fonte, '2026-08-05', '2026-11-12', '2026-11-12'],
    [A::Fonte, '2026-08-05', null, '2026-08-05'],
    [A::Fonte, null, '2026-11-12', '2026-11-12'],
    [A::Edital, '2026-11-20', '2026-11-12', '2026-11-12'],
]);
