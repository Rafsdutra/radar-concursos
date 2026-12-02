<?php

declare(strict_types=1);

use App\Domain\Concursos\Cargos\CargoName;
use App\Domain\Normalization\TextNormalizer as T;

mutates(CargoName::class);

/** Quadro como sai do pdftotext -layout: nome quebrado em linhas e intercalado com outras colunas. */
const QUADRO = <<<'TXT'
     Agente Comunitário
                                                              Provas
5    de     Saúde   UBS    C.R.     A           Médio                      40h   R$ 3.036,00
                                                             Objetivas
     Esperança
14 Nutricionista               C.R.      Objetivas     Superior     20h     R$ 2.878,92
TXT;

it('acha o nome no texto mesmo quebrado em linhas e intercalado com outras colunas', function (string $nome, bool $acha) {
    expect(CargoName::foundIn(T::normalize($nome), T::normalize(QUADRO)))->toBe($acha);
})->with([
    'nome inteiro' => ['Nutricionista', true],
    'quebrado em três linhas' => ['Agente Comunitário de Saúde UBS Esperança', true],
    'palavra que não existe' => ['Agente Comunitário de Saúde UBS Caic', false],
    'texto vazio (PDF escaneado)' => ['', false],
]);

it('não aceita palavras espalhadas pelo edital, longe umas das outras', function () {
    $texto = T::normalize('Nutricionista ' . str_repeat('lorem ipsum dolor ', 40) . ' Esportivo');

    expect(CargoName::foundIn('nutricionista esportivo', $texto))->toBeFalse()
        ->and(CargoName::foundIn('nutricionista', ''))->toBeFalse();
});

it('identifica pedaço de nome e nome contido', function () {
    expect(CargoName::isPartOf('de votorantim', 'agente comunitario de saude ubs votorantim'))->toBeTrue()
        ->and(CargoName::isPartOf('agente comunitario de saude', 'agente comunitario de saude esf centro'))->toBeTrue()
        ->and(CargoName::isPartOf('contador', 'contador'))->toBeFalse()
        ->and(CargoName::isPartOf('de da', 'contador'))->toBeFalse()
        ->and(CargoName::contained('desenvolvimento sistemas', 'tecnico em desenvolvimento de sistemas'))->toBeTrue()
        ->and(CargoName::contained('tecnico em desenvolvimento de sistemas', 'desenvolvimento sistemas'))->toBeTrue()
        ->and(CargoName::contained('medico', 'enfermeiro'))->toBeFalse()
        ->and(CargoName::contained('', 'enfermeiro'))->toBeFalse();
});

it('reconhece a mistura de duas linhas vizinhas, mas não a de três', function () {
    $ubs = ['agente comunitario de saude ubs esperanca', 'agente comunitario de saude ubs caic', 'tecnico em enfermagem'];

    expect(CargoName::coveredBy('esperanca agente comunitario de saude ubs caic agente comunitario', $ubs))->toBeTrue()
        ->and(CargoName::coveredBy('de votorantim', ['agente comunitario de saude ubs votorantim']))->toBeTrue()
        ->and(CargoName::coveredBy('caic tecnico esperanca', $ubs))->toBeFalse()
        ->and(CargoName::coveredBy('tecnico em enfermagem', $ubs))->toBeFalse()
        ->and(CargoName::coveredBy('psicologo', $ubs))->toBeFalse();
});

it('reconhece o nome contaminado pela linha vizinha', function () {
    $lista = ['agente de combate as endemias', 'agente comunitario de saude ubs galvani', 'tecnico de enfermagem do trabalho', 'tecnico de saude bucal'];

    expect(CargoName::contaminated('galvani agente de combate as endemias', 'agente de combate as endemias', $lista))->toBeTrue()
        ->and(CargoName::contaminated('trabalho tecnico de saude bucal', 'tecnico de saude bucal', $lista))->toBeTrue()
        // A palavra a mais não é de outro cargo: não é contaminação, é outro nome.
        ->and(CargoName::contaminated('agente de combate as endemias rural', 'agente de combate as endemias', $lista))->toBeFalse()
        ->and(CargoName::contaminated('tecnico de saude bucal', 'tecnico de saude bucal', $lista))->toBeFalse();
});

it('escreve as siglas por extenso na identidade do cargo', function (string $a, string $b) {
    expect(CargoName::identity($a))->toBe(CargoName::identity($b));
})->with([
    ['analista de conteudo e ia', 'analista de conteudo e inteligencia artificial'],
    ['analista de ti', 'analista de tecnologia da informacao'],
    ['analista de rh', 'analista de recursos humanos'],
]);

it('não mexe em sigla que é pedaço de palavra', function () {
    expect(CargoName::identity('tecnico em iluminacao'))->toBe('tecnico em iluminacao')
        ->and(CargoName::identity('auxiliar de tia'))->toBe('auxiliar de tia');
});
