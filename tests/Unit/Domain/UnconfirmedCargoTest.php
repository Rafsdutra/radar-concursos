<?php

declare(strict_types=1);

use App\Domain\Concursos\Cargos\UnconfirmedCargo;

it('marca para a IA o nome sem vaga, sem salário e sem nome de ocupação', function (string $nome) {
    expect(UnconfirmedCargo::matches($nome, false))->toBeTrue();
})->with([
    'Atenção e vigilância',
    'Autocontrole emocional e controle de impulsos',
    'Prestador de serviços à Justiça Eleitoral',
    'Doador de medula óssea',
    'Matemática',
]);

it('não marca nome de ocupação, nem item com vaga ou salário, nem o cargo genérico', function () {
    expect(UnconfirmedCargo::matches('Guarda Municipal', false))->toBeFalse()
        ->and(UnconfirmedCargo::matches('Técnico em Enfermagem', false))->toBeFalse()
        ->and(UnconfirmedCargo::matches('Escrivão de Polícia', false))->toBeFalse()
        ->and(UnconfirmedCargo::matches('Atenção e vigilância', true))->toBeFalse()
        ->and(UnconfirmedCargo::matches('Vários cargos', false))->toBeFalse();
});
