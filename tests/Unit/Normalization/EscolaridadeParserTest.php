<?php

declare(strict_types=1);

use App\Domain\Enums\Escolaridade;
use App\Domain\Normalization\EscolaridadeParser;

it('mapeia variações de escolaridade para o enum', function (string $text, ?Escolaridade $expected) {
    expect(EscolaridadeParser::parse($text))->toBe($expected);
})->with([
    ['Ensino médio completo', Escolaridade::Medio],
    ['Nível médio/técnico', Escolaridade::Tecnico],
    ['Curso técnico em enfermagem', Escolaridade::Tecnico],
    ['Graduação em qualquer área', Escolaridade::Superior],
    ['Nível superior', Escolaridade::Superior],
    ['Bacharelado em Direito', Escolaridade::Superior],
    ['Ensino fundamental incompleto', Escolaridade::Fundamental],
    ['Alfabetizado', Escolaridade::Fundamental],
    ['Experiência comprovada', null],
]);

it('lista todos os níveis citados', function () {
    expect(EscolaridadeParser::parseMany('Fundamental / Médio / Técnico / Superior'))
        ->toBe([Escolaridade::Fundamental, Escolaridade::Medio, Escolaridade::Tecnico, Escolaridade::Superior])
        ->and(EscolaridadeParser::parseMany('Médio / Superior'))->toBe([Escolaridade::Medio, Escolaridade::Superior]);
});

it('infere escolaridade pelo nome do cargo quando é inequívoco', function (string $cargo, ?Escolaridade $expected) {
    expect(EscolaridadeParser::inferFromCargo($cargo))->toBe($expected);
})->with([
    ['Advogado', Escolaridade::Superior],
    ['Analista de Sistemas', Escolaridade::Superior],
    ['Engenheiro Civil', Escolaridade::Superior],
    ['Técnico em Enfermagem', Escolaridade::Tecnico],
    ['Auxiliar Legislativo', null],
    ['Agente Administrativo', null],
]);
