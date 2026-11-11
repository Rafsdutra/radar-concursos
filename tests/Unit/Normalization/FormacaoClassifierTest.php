<?php

declare(strict_types=1);

use App\Domain\Enums\Escolaridade as E;
use App\Domain\Enums\Formacao as F;
use App\Domain\Normalization\EscolaridadeParser;
use App\Domain\Normalization\FormacaoClassifier;
use App\Domain\Normalization\TecnicoEnfermagemDetector;
use App\Domain\Normalization\TiDetector;
use App\Infrastructure\Sources\Extraction\NewsTextExtractor;

it('classifica a formação exigida pelo cargo', function (string $cargo, ?E $esc, ?F $expected) {
    expect(FormacaoClassifier::classify($cargo, $esc, TiDetector::isTi($cargo), TecnicoEnfermagemDetector::matches($cargo)))->toBe($expected);
})->with([
    // TI
    ['Analista de Sistemas', E::Superior, F::Ti],
    ['Técnico em Informática', E::Tecnico, F::Ti],
    // Técnico em Enfermagem (área prioritária, como TI)
    ['Técnico em Enfermagem', E::Tecnico, F::TecnicoEnfermagem],
    ['Técnico(a) de Enfermagem', E::Tecnico, F::TecnicoEnfermagem],
    // Qualquer área
    ['Analista Administrativo', E::Superior, F::QualquerArea],
    ['Escrivão de Polícia', E::Superior, F::QualquerArea],
    ['Soldado do Quadro de Praças Policial Militar', E::Superior, F::QualquerArea],
    ['Auditor Fiscal da Receita Estadual', E::Superior, F::QualquerArea],
    ['Técnico Judiciário', E::Medio, F::QualquerArea],
    ['Agente Administrativo', E::Medio, F::QualquerArea],
    ['Assistente Legislativo', E::Medio, F::QualquerArea],
    ['Guarda Municipal', E::Medio, F::QualquerArea],
    ['Agente Comunitário de Saúde', E::Medio, F::QualquerArea],
    ['Auxiliar Legislativo', null, F::QualquerArea],
    // Específica
    ['Médico Pediatra', E::Superior, F::Especifica],
    ['Professor de Matemática', E::Superior, F::Especifica],
    ['Professor de Informática', E::Superior, F::Especifica],
    ['Engenheiro Civil', E::Superior, F::Especifica],
    ['Advogado', E::Superior, F::Especifica],
    ['Contador', E::Superior, F::Especifica],
    ['Enfermeiro', E::Superior, F::Especifica],
    ['Auxiliar de Enfermagem', E::Medio, F::Especifica],
    ['Técnico em Contabilidade', E::Tecnico, F::Especifica],
    ['Língua Portuguesa', null, F::Especifica],
    ['Atendente de Consultório Dentário', null, F::Especifica],
    // Nível médio genérico sem sinal: não exige formação
    ['Auxiliar de Secretaria', E::Medio, F::QualquerArea],
    ['Recepcionista', E::Medio, F::QualquerArea],
    // Superior sem sinal: a confirmar
    ['Analista Legislativo', E::Superior, null],
    ['Analista Judiciário', E::Superior, null],
    ['Vários cargos', E::Superior, null],
]);

it('infere nível fundamental para ofícios', function (string $cargo) {
    expect(EscolaridadeParser::inferFromCargo($cargo))->toBe(E::Fundamental);
})->with(['Motorista', 'Pedreiro', 'Merendeira', 'Auxiliar de Serviços Gerais', 'Operador de Máquinas', 'Mecânico']);

it('descarta pseudo-cargos extraídos de listas', function (string $nome, bool $noise) {
    expect(NewsTextExtractor::isNoiseName($nome))->toBe($noise);
})->with([
    ['Grupo IV', true],
    ['Pessoas com deficiência', true],
    ['Ampla concorrência', true],
    ['Edital nº 03/2026', true],
    ['Analista de Sistemas', false],
    ['Agente de Trânsito', false],
]);

it('reconhece "graduação em qualquer área" no texto da fonte', function () {
    $news = app(NewsTextExtractor::class)->extract([
        ['type' => 'p', 'text' => 'Para o cargo de nível superior, com exigência de graduação em qualquer área, há vagas para Analista de Controle (3).'],
        ['type' => 'p', 'text' => 'Também há vagas para Contador (1), com formação em Ciências Contábeis.'],
    ]);
    $byName = collect($news->cargos)->keyBy('nome');

    expect($byName['Analista de Controle']->formacao)->toBe(F::QualquerArea)
        ->and($byName['Contador']->formacao)->toBeNull();
});
