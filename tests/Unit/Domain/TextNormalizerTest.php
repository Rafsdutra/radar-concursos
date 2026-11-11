<?php

declare(strict_types=1);

use App\Domain\Normalization\TextNormalizer;

it('normaliza texto para comparação', function (?string $input, string $expected) {
    expect(TextNormalizer::normalize($input))->toBe($expected);
})->with([
    ['Prefeitura Municipal de São José dos Pinhais', 'prefeitura municipal de sao jose dos pinhais'],
    ['  TRIBUNAL   de Justiça  ', 'tribunal de justica'],
    ['Câmara Municipal de Chapecó/SC', 'camara municipal de chapeco/sc'],
    ['Edital nº 01/2026', 'edital no 01/2026'],
    [null, ''],
]);
