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

it('frase que apresenta a lista de uma etapa não é rótulo: requisitos da avaliação não viram cargos', function () {
    // Gran Cursos, GCM Balneário Camboriú: o parágrafo da avaliação psicológica cita "o cargo".
    expect(extractCargos([
        ['h', 'Cargos e vagas'],
        ['li', 'Guarda Municipal (Vencimento-base de R$ 3.768,23)'],
        ['h', 'Avaliação Psicológica'],
        ['p', 'A etapa verificará a compatibilidade do candidato com as atribuições do cargo.'],
        ['p', 'O edital prevê a análise de requisitos como:'],
        ['li', 'Atenção e vigilância;'],
        ['li', 'Autocontrole emocional e controle de impulsos;'],
    ]))->toBe(['Guarda Municipal']);
});

it('frase que apresenta a lista e fala de cargos mantém a seção', function () {
    expect(extractCargos([
        ['p', 'O concurso oferece vagas para os cargos de nível superior.'],
        ['p', 'Os cargos da secretaria têm as seguintes vagas:'],
        ['li', 'Contador (2 vagas)'],
    ]))->toBe(['Contador']);
});

it('as disciplinas da prova por cargo não viram cargos', function () {
    // Gran Cursos, SUSEP: os parágrafos citam "o cargo", mas apresentam as disciplinas.
    expect(extractCargos([
        ['p', 'Foram solicitadas vagas para os cargos de:'],
        ['li', 'Agente Executivo (70 vagas)'],
        ['h', 'Disciplinas'],
        ['p', 'Saiba quais disciplinas foram exigidas de acordo com o cargo:'],
        ['p', 'Conhecimentos gerais (para todos os cargos)'],
        ['li', 'Mercado de Seguros, Previdência Complementar Aberta, Capitalização e Resseguros: 20 questões.'],
        ['p', 'Conhecimentos específicos para o Cargo 4: Analista Técnico (Tecnologia da Informação e Ciência de Dados)'],
        ['li', 'Engenharia de Software: 20 questões;'],
        ['li', 'Gestão de TI: 10 questões.'],
    ]))->toBe(['Agente Executivo']);
});

it('disciplinas de professor continuam sendo áreas do cargo', function () {
    expect(extractCargos([
        ['p', 'Há vagas para professor nas seguintes disciplinas:'],
        ['li', 'Matemática (3 vagas)'],
    ]))->toBe(['Matemática']);
});

it('rótulo sem uma seção de cargos antes não abre a seção', function () {
    expect(extractCargos([
        ['p', 'Secretaria de Estado da Educação (SEDUC)'],
        ['li', 'Inscrição pela internet'],
    ]))->toBe([]);
});
