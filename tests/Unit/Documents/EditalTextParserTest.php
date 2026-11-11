<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawCargo;
use App\Domain\Enums\Escolaridade;
use App\Infrastructure\Documents\EditalTextParser;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->data = (new EditalTextParser())->parse(fixtureContents('editais/ivoti_abertura.txt'), CarbonImmutable::parse('2026-09-20'));
    $this->cargos = collect($this->data->cargos)->keyBy(fn(RawCargo $c) => $c->nome);
});

it('lê todo o quadro de cargos, inclusive nomes e vagas quebrados em várias linhas', function () {
    expect($this->data->cargos)->toHaveCount(31)
        ->and($this->cargos->keys()->all())->toContain(
            'Operador de Máquinas',
            'Atendente de Farmácia',
            'Telefonista-Recepcionista',
            'Auditor Fiscal da Receita Municipal',
            'Professor - Língua Alemã',
        );

    $fiscal = $this->cargos->get('Fiscal Sanitário');
    expect($fiscal->vagas)->toBe(1)                 // "1 + C.R." na linha de cima
        ->and($fiscal->cadastroReserva)->toBeTrue()
        ->and($fiscal->escolaridade)->toBe(Escolaridade::Superior)
        ->and($fiscal->salario?->base)->toBe(573890)
        ->and($fiscal->jornada)->toBe('40h');

    expect($this->cargos->get('Eletricista')->vagas)->toBeNull()
        ->and($this->cargos->get('Eletricista')->escolaridade)->toBe(Escolaridade::Fundamental)
        ->and($this->cargos->get('Técnico em Saúde Bucal')->escolaridade)->toBe(Escolaridade::Tecnico)
        ->and($this->cargos->get('Médico - Ginecologista')->salario?->base)->toBe(1044834);
});

it('lê o cronograma, as taxas e o número do edital', function () {
    expect($this->data->inscricaoInicio?->toDateString())->toBe('2026-09-18')
        ->and($this->data->inscricaoFim?->toDateString())->toBe('2026-10-15')
        ->and($this->data->dataProva?->toDateString())->toBe('2026-11-22')
        ->and($this->data->taxaMin)->toBe(10575)
        ->and($this->data->taxaMax)->toBe(21150)
        ->and($this->data->numeroEdital)->toBe('01/2026')
        ->and($this->data->gaps())->toBe([])
        ->and($this->data->confianca())->toBe(0.9);
});

it('não inventa cargos num aviso sem quadro de vagas', function () {
    $data = (new EditalTextParser())->parse("AVISO\n\nProrroga-se o início das inscrições até 19/04/2027.\n", CarbonImmutable::parse('2026-10-20'));

    expect($data->cargos)->toBe([])
        ->and($data->gaps())->toContain('cargos');
});
