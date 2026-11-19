<?php

declare(strict_types=1);

use App\Infrastructure\Sources\Extraction\NewsTextExtractor;

/** @param  list<array{0: string, 1: string}>  $blocks  [tipo, texto] */
function extractCargos(array $blocks): array
{
    $news = (new NewsTextExtractor())->extract(array_map(static fn(array $b) => ['type' => $b[0], 'text' => $b[1]], $blocks));

    return array_map(static fn($c) => $c->nome, $news->cargos);
}

it('rótulos de grupo entre as listas mantêm a seção de cargos', function () {
    expect(extractCargos([
        ['p', 'Segundo o edital, as oportunidades são para os cargos de:'],
        ['p', 'Secretaria de Estado da Educação (SEDUC)'],
        ['li', 'Professor de Arte (79 vagas)'],
        ['p', 'Nível superior'],
        ['li', 'Auditor, Área Geral (14 vagas)'],
    ]))->toBe(['Professor de Arte', 'Auditor, Área Geral']);
});

it('uma frase comum encerra a seção: listas seguintes não viram cargos', function () {
    expect(extractCargos([
        ['p', 'As vagas são para os cargos de:'],
        ['li', 'Contador (2 vagas)'],
        ['p', 'Os candidatos deverão apresentar os documentos a seguir no dia da posse.'],
        ['li', 'Carteira de identidade'],
        ['li', 'Comprovante de residência'],
    ]))->toBe(['Contador']);
});

it('rótulo sem uma seção de cargos antes não abre a seção', function () {
    expect(extractCargos([
        ['p', 'Secretaria de Estado da Educação (SEDUC)'],
        ['li', 'Inscrição pela internet'],
    ]))->toBe([]);
});
