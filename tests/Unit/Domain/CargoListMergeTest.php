<?php

declare(strict_types=1);

use App\Domain\Concursos\Authority\AuthorityStamps;
use App\Domain\Concursos\Cargos\CargoListMerge;
use App\Domain\Concursos\Cargos\CargoMergePlan;
use App\Domain\Concursos\Cargos\CargoRef;
use App\Domain\Concursos\Cargos\CargoResolution;
use App\Domain\Concursos\Cargos\GenericCargo;
use App\Domain\Enums\DataAuthority as A;

mutates(CargoListMerge::class);

/** @param  array<string, mixed>  $fillable */
function cargoRef(string $key, int $authority = 1, array $fillable = [], bool $cr = false): CargoRef
{
    return new CargoRef($key, AuthorityStamps::fromArray($authority > 1 ? ['vagas' => $authority] : []), $fillable, $cr);
}

/** @return array{delete: list<string>, drop: list<string>, move: list<string>, resolved: list<string>} */
function planSummary(CargoMergePlan $plan): array
{
    return [
        'delete' => $plan->deleteOurs,
        'drop' => $plan->dropTheirs,
        'move' => $plan->moveTheirs,
        'resolved' => array_map(fn(CargoResolution $r) => $r->key . ($r->theirsWins ? ':deles' : ':nosso'), $plan->resolved),
    ];
}

it('listas da mesma autoridade: união', function () {
    $plan = CargoListMerge::plan([cargoRef('contador'), cargoRef('medico')], [cargoRef('medico'), cargoRef('enfermeiro')]);

    expect(planSummary($plan))->toBe(['delete' => [], 'drop' => [], 'move' => ['enfermeiro'], 'resolved' => ['medico:nosso']]);
});

it('a lista do edital do duplicado substitui a do agregador', function () {
    $plan = CargoListMerge::plan(
        [cargoRef('professor de ciencias'), cargoRef('contador')],
        [cargoRef('professor ciencias', 2), cargoRef('contador', 2)],
    );

    expect(planSummary($plan))->toBe(['delete' => ['professor de ciencias'], 'drop' => [], 'move' => ['professor ciencias'], 'resolved' => ['contador:deles']]);
});

it('a lista do edital do que fica descarta as variações do duplicado', function () {
    $plan = CargoListMerge::plan([cargoRef('professor ciencias', 3)], [cargoRef('professor de ciencias'), cargoRef('contador')]);

    expect(planSummary($plan))->toBe(['delete' => [], 'drop' => ['professor de ciencias', 'contador'], 'move' => [], 'resolved' => []]);
});

it('mesmo cargo: vence quem tem mais autoridade, completado pelo outro', function () {
    $plan = CargoListMerge::plan(
        [cargoRef('contador', 1, ['vagas' => 2, 'jornada' => '40h', 'lotacao' => null], cr: true)],
        [cargoRef('contador', 2, ['vagas' => 3, 'jornada' => null, 'lotacao' => null])],
    );

    expect($plan->resolved)->toEqual([new CargoResolution('contador', theirsWins: true, fill: ['jornada' => '40h'], cadastroReserva: true)]);
});

it('mesmo cargo com a mesma autoridade: fica o que já estava', function () {
    $plan = CargoListMerge::plan([cargoRef('contador', 2, ['vagas' => null])], [cargoRef('contador', 2, ['vagas' => 5])]);

    expect($plan->resolved)->toEqual([new CargoResolution('contador', theirsWins: false, fill: ['vagas' => 5], cadastroReserva: false)]);
});

it('cargo genérico sai quando algum lado traz cargo de verdade', function (array $ours, array $theirs, array $esperado) {
    expect(planSummary(CargoListMerge::plan($ours, $theirs)))->toBe($esperado);
})->with([
    'genérico × real' => [[cargoRef(GenericCargo::KEY)], [cargoRef('contador')], ['delete' => [GenericCargo::KEY], 'drop' => [], 'move' => ['contador'], 'resolved' => []]],
    'real × genérico' => [[cargoRef('contador')], [cargoRef(GenericCargo::KEY)], ['delete' => [], 'drop' => [GenericCargo::KEY], 'move' => [], 'resolved' => []]],
    'genérico × genérico' => [[cargoRef(GenericCargo::KEY)], [cargoRef(GenericCargo::KEY)], ['delete' => [], 'drop' => [], 'move' => [], 'resolved' => [GenericCargo::KEY . ':nosso']]],
    'nada × genérico' => [[], [cargoRef(GenericCargo::KEY)], ['delete' => [], 'drop' => [], 'move' => [GenericCargo::KEY], 'resolved' => []]],
]);

it('a lista de autoridade maior decide mesmo quando o genérico está do outro lado', function () {
    $plan = CargoListMerge::plan([cargoRef(GenericCargo::KEY), cargoRef('contador')], [cargoRef('contador', 2), cargoRef('medico', 2)]);

    expect(planSummary($plan))->toBe(['delete' => [GenericCargo::KEY], 'drop' => [], 'move' => ['medico'], 'resolved' => ['contador:deles']]);
});

it('só quem noticia é barrado de acrescentar cargo a uma lista lida do edital', function (A $lista, A $quem, bool $aceita) {
    expect(CargoListMerge::acceptsNew($lista, $quem))->toBe($aceita);
})->with([
    [A::Fonte, A::Fonte, true],
    [A::Edital, A::Fonte, false],
    [A::Manual, A::Fonte, false],
    [A::Edital, A::Edital, true],
    [A::Manual, A::Edital, true],
    [A::Manual, A::Manual, true],
]);

it('a autoridade da lista é a do cargo mais forte', function () {
    expect(CargoListMerge::listAuthority([]))->toBe(A::Fonte)
        ->and(CargoListMerge::listAuthority([cargoRef('a'), cargoRef('b', 2), cargoRef('c')]))->toBe(A::Edital)
        ->and(CargoListMerge::listAuthority([cargoRef('a', 3), cargoRef('b', 2)]))->toBe(A::Manual);
});
