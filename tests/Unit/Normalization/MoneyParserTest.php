<?php

declare(strict_types=1);

use App\Domain\Normalization\MoneyParser;

it('converte valores em reais para centavos', function (string $input, ?int $expected) {
    expect(MoneyParser::toCentavos($input))->toBe($expected);
})->with([
    ['4.512,33', 451233],
    ['4512,33', 451233],
    ['7.997', 799700],
    ['14.117,18', 1411718],
    ['abc', null],
]);

it('interpreta textos de remuneração', function (string $text, ?int $base, ?int $total, ?int $min, ?int $max) {
    $s = MoneyParser::parse($text);

    expect([$s->base, $s->total, $s->min, $s->max])->toBe([$base, $total, $min, $max]);
})->with([
    'valor simples' => ['R$ 4.512,33', 451233, 451233, null, null],
    'vencimento + gratificação sem valor' => ['4.512,33 + gratificação', 451233, null, null, null],
    'vencimento + gratificação com valor' => ['R$ 3.000,00 + R$ 1.000,00 de gratificação', 300000, 400000, null, null],
    'faixa "de ... a ..."' => ['de R$ 3.800 a R$ 6.200', null, null, 380000, 620000],
    'faixa "entre ... e ..."' => ['salários entre R$ 3.800,00 e R$ 6.200,00', null, null, 380000, 620000],
    'faixa em frase' => ['As remunerações iniciais vão de R$ 2.236,01 a R$ 5.403,69.', null, null, 223601, 540369],
    'teto' => ['17 vagas até R$ 5.403,69', null, null, null, 540369],
    'mil' => ['salário de R$ 5,4 mil', 540000, 540000, null, null],
    'vencimento básico' => ['vencimento básico de R$ 2.000,00', 200000, null, null, null],
]);

it('marca como desconhecido o que não tem valor', function (?string $text) {
    expect(MoneyParser::parse($text)->isUnknown())->toBeTrue();
})->with(['a definir', 'Não informado', '40 horas semanais', '', null]);

it('não confunde números comuns com dinheiro', function () {
    expect(MoneyParser::amounts('jornada de 40 horas, 12 vagas'))->toBe([]);
});
