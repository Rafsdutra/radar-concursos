<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawCargo;
use App\Application\Evaluation\DraftExpected;
use App\Application\Evaluation\ExpectedEdital;
use App\Application\Evaluation\ExtractionScorer;
use App\Application\Evaluation\Reading;
use App\Application\Evaluation\Score;
use App\Domain\Enums\Escolaridade as E;
use App\Domain\Normalization\SalaryInfo;
use Carbon\CarbonImmutable;

/** @param  list<array<string, mixed>>  $cargos */
function gabarito(array $cargos, array $edital = []): ExpectedEdital
{
    return ExpectedEdital::fromArray([...$edital, 'cargos' => $cargos]);
}

it('casa cargos pelo nome e, se não houver igual, pelo nome contido único', function () {
    $gold = gabarito([['nome' => 'Professor de Matemática'], ['nome' => 'Agente Comunitário de Saúde UBS Centro'], ['nome' => 'Médico']]);
    $reading = new Reading([new RawCargo('PROFESSOR DE MATEMÁTICA'), new RawCargo('Agente Comunitário de Saúde'), new RawCargo('Vários cargos'), new RawCargo('Inventado')]);

    $score = ExtractionScorer::score($gold, $reading);

    expect([$score->expected, $score->found, $score->read])->toBe([3, 2, 3])
        ->and($score->recall())->toBe(2 / 3)
        ->and($score->precision())->toBe(2 / 3)
        // Achou o agente pelo nome contido, mas o nome mostrado não é o do edital.
        ->and($score->fields['nome'])->toBe([1, 2]);
});

it('um cargo lido vale para um só cargo do gabarito; candidatos ambíguos não casam', function () {
    // Leu o cargo, mas não as lotações: crédito por uma delas.
    $lotacoes = gabarito([['nome' => 'Agente Comunitário de Saúde ESF Centro'], ['nome' => 'Agente Comunitário de Saúde ESF Interior']]);
    // Dois cargos lidos cabem no mesmo nome do gabarito: não dá para escolher.
    $ambiguo = gabarito([['nome' => 'Professor de Educação Física e Artes']]);

    expect(ExtractionScorer::score($lotacoes, new Reading([new RawCargo('Agente Comunitário de Saúde')]))->found)->toBe(1)
        ->and(ExtractionScorer::score($ambiguo, new Reading([new RawCargo('Educação Física'), new RawCargo('Artes')]))->found)->toBe(0);
});

it('compara cada campo do gabarito; cargo não encontrado erra todos', function () {
    $gold = gabarito([
        ['nome' => 'Contador', 'vagas' => 2, 'escolaridade' => 'superior', 'salario_reais' => 6364.81, 'jornada' => '40h'],
        ['nome' => 'Médico', 'vagas' => 1, 'salario_reais' => 9000],
    ]);
    $reading = new Reading([new RawCargo('Contador', 2, escolaridade: E::Superior, salario: new SalaryInfo(base: 636481), jornada: '40 horas semanais')]);

    $score = ExtractionScorer::score($gold, $reading, 'x');

    expect($score->fields)->toBe(['nome' => [1, 1], 'vagas' => [1, 2], 'escolaridade' => [1, 1], 'salario' => [1, 2], 'jornada' => [1, 1]])
        ->and($score->misses[0])->toBe('x: cargo não encontrado: Médico');
});

it('só cadastro reserva: zero vagas e vagas não informadas são o mesmo', function (?int $vagas, bool $cr, bool $certo) {
    $gold = gabarito([['nome' => 'Contador', 'vagas' => 0, 'cadastro_reserva' => true]]);

    expect(ExtractionScorer::score($gold, new Reading([new RawCargo('Contador', $vagas, $cr)]))->fields['vagas'])->toBe([$certo ? 1 : 0, 1]);
})->with([
    'regras: nulo + CR' => [null, true, true],
    'IA: zero + CR' => [0, true, true],
    'nulo sem CR' => [null, false, false],
    'vagas erradas' => [1, true, false],
]);

it('o salário avaliado é o que o sistema mostra: base, ou total quando não há base', function (?int $base, ?int $total, bool $certo) {
    $gold = gabarito([['nome' => 'Médico', 'salario_reais' => 8251.66]]);
    $reading = new Reading([new RawCargo('Médico', salario: new SalaryInfo(base: $base, total: $total))]);

    expect(ExtractionScorer::score($gold, $reading)->accuracy('salario'))->toBe($certo ? 1.0 : 0.0);
})->with([
    [825166, 2482193, true],
    [null, 825166, true],
    [16000, 825166, false],
]);

it('jornada compara as horas, não a escrita', function (string $lida, bool $certo) {
    $gold = gabarito([['nome' => 'Médico', 'jornada' => '20h']]);

    expect(ExtractionScorer::score($gold, new Reading([new RawCargo('Médico', jornada: $lida)]))->accuracy('jornada'))->toBe($certo ? 1.0 : 0.0);
})->with([['20 horas', true], ['20hs', true], ['20h/30h', false], ['40h', false]]);

it('avalia os dados do edital; o número do edital ignora zeros à esquerda e sufixos', function () {
    $gold = gabarito([], ['numero_edital' => '01/2025', 'inscricao_fim' => '2025-09-09', 'taxa_min_reais' => 160, 'data_prova' => null]);
    $reading = new Reading([], numeroEdital: '001/2025/CC-EBTT', inscricaoFim: CarbonImmutable::parse('2025-09-10'), taxaMin: 16000);

    expect(ExtractionScorer::score($gold, $reading)->fields)->toBe(['numero_edital' => [1, 1], 'inscricao_fim' => [0, 1], 'taxa_min' => [1, 1]]);
});

it('soma pontuações de editais diferentes', function () {
    $a = new Score(10, 8, 9, ['salario' => [7, 10]], 2, ['a']);
    $b = new Score(5, 5, 5, ['salario' => [5, 5], 'vagas' => [4, 5]], 1, ['b']);

    $sum = $a->plus($b);

    expect([$sum->expected, $sum->found, $sum->read, $sum->conflicts])->toBe([15, 13, 14, 3])
        ->and($sum->fields)->toBe(['salario' => [12, 15], 'vagas' => [4, 5]])
        ->and($sum->accuracy('salario'))->toBe(0.8)
        ->and($sum->accuracy('jornada'))->toBeNull()
        ->and((new Score())->recall())->toBeNull();
});

it('o rascunho aceita o que as leituras concordam e marca o resto para conferir', function () {
    $rules = new Reading([
        new RawCargo('Contador', null, true, E::Superior, new SalaryInfo(base: 636481), '40h'),
        new RawCargo('Tesoureiro', null, true, E::Superior, new SalaryInfo(base: 646457), '40h'),
        new RawCargo('de Votorantim'),
    ], numeroEdital: '01/2026');
    $llm = new Reading([
        new RawCargo('Contador', 0, true, E::Superior, new SalaryInfo(base: 636481), '40h'),
        new RawCargo('Tesoureiro', 0, true, E::Tecnico, new SalaryInfo(base: 646457), '40h'),
        new RawCargo('Nutricionista', 0, true, E::Superior, new SalaryInfo(base: 287892), '20h'),
    ], numeroEdital: '01/2026', inscricaoFim: CarbonImmutable::parse('2026-11-18'));

    [$draft, $pending] = DraftExpected::draft($rules, $llm);
    $cargos = collect($draft['cargos'])->keyBy('nome');

    expect($pending)->toBe(3)
        ->and($draft['inscricao_fim'])->toBe('2026-11-18')
        ->and($cargos['Contador'])->toMatchArray(['_fonte' => 'regras+ia', 'vagas' => 0, 'escolaridade' => 'superior', 'salario_reais' => 6364.81])
        ->and($cargos['Contador'])->not->toHaveKey('_conferir')
        ->and($cargos['Tesoureiro']['escolaridade'])->toBeNull()
        ->and($cargos['Tesoureiro']['_conferir'])->toBe(['escolaridade' => ['regras' => 'superior', 'ia' => 'tecnico']])
        ->and($cargos['de Votorantim']['_fonte'])->toBe('só regras')
        ->and($cargos['Nutricionista']['_fonte'])->toBe('só ia');
});
