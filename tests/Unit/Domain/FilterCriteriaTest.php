<?php

declare(strict_types=1);

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\SalarioCampo;
use App\Domain\Filtering\FilterCriteria;

it('tem os critérios padrão da especificação', function () {
    $c = FilterCriteria::defaults();

    expect($c->ufs)->toBe(['PR', 'SC', 'RS', 'MA'])
        ->and($c->escolaridades)->toBe([Escolaridade::Medio, Escolaridade::Superior])
        ->and($c->salarioMinimoCentavos)->toBe(400_000)
        ->and($c->faixaModo)->toBe(FaixaSalarialModo::Maximo)
        ->and($c->incluirAConfirmar)->toBeTrue()
        ->and(array_map(fn($f) => $f->value, $c->formacoes))->toBe(['qualquer_area', 'ti', 'tecnico_enfermagem'])
        ->and($c->formacoesExcecoes)->toBe([]);
});

it('faz round-trip entre array e objeto', function () {
    $c = new FilterCriteria(
        ufs: ['PR'],
        escolaridades: [Escolaridade::Superior],
        salarioMinimoCentavos: 650_000,
        salarioCampo: SalarioCampo::SalarioBase,
        faixaModo: FaixaSalarialModo::Minimo,
        apenasPrioritarios: true,
    );

    expect(FilterCriteria::fromArray($c->toArray()))->toEqual($c);
});

it('ignora valores inválidos e usa padrões para chaves ausentes', function () {
    $c = FilterCriteria::fromArray([
        'escolaridades' => ['superior', 'doutorado'],
        'salario_campo' => 'inexistente',
    ]);

    expect($c->escolaridades)->toBe([Escolaridade::Superior])
        ->and($c->salarioCampo)->toBe(SalarioCampo::RemuneracaoTotal)
        ->and($c->ufs)->toBe(['PR', 'SC', 'RS', 'MA']);
});

it('trata técnico como médio no filtro', function () {
    expect(Escolaridade::Tecnico->nivelFiltro())->toBe(Escolaridade::Medio)
        ->and(Escolaridade::Superior->nivelFiltro())->toBe(Escolaridade::Superior);
});
