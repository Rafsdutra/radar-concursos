<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawCargo;
use App\Application\Documents\EditalData;
use App\Domain\Enums\Escolaridade;
use App\Infrastructure\Documents\EditalTextParser;
use Carbon\CarbonImmutable;

/**
 * Quadro de cargos com coluna CHS (modelo do Instituto Objetiva). Trechos reais de editais
 * extraídos com `pdftotext -layout`.
 */
function parseObjetiva(string $fixture): EditalData
{
    return (new EditalTextParser())->parse(fixtureContents("editais/{$fixture}.txt"), CarbonImmutable::parse('2026-11-11'));
}

/** @return array<string, RawCargo> */
function cargosPorNome(EditalData $data): array
{
    return collect($data->cargos)->keyBy(fn(RawCargo $c) => $c->nome)->all();
}

it('lê o quadro simples: nome, vagas, CR, escolaridade, vencimento, CHS, taxa e cronograma', function () {
    $data = parseObjetiva('objetiva_novo_xingu');
    $cargos = cargosPorNome($data);

    expect($data->cargos)->toHaveCount(15)
        ->and($data->taxaMin)->toBe(9000)
        ->and($data->taxaMax)->toBe(15000)
        ->and($data->inscricaoInicio?->toDateString())->toBe('2026-10-30')
        ->and($data->inscricaoFim?->toDateString())->toBe('2026-11-30')
        ->and($data->numeroEdital)->toBe('01/2026');

    $agente = $cargos['Agente Administrativo'];
    expect($agente->vagas)->toBe(1)
        ->and($agente->cadastroReserva)->toBeTrue()
        ->and($agente->escolaridade)->toBe(Escolaridade::Medio)
        ->and($agente->salario?->base)->toBe(191617)
        ->and($agente->jornada)->toBe('40h');

    // Nome colado aos requisitos com um só espaço.
    expect($cargos)->toHaveKey('Auditor Fiscal da Receita Municipal')
        // Só cadastro reserva.
        ->and($cargos['Engenheiro Civil']->vagas)->toBeNull()
        ->and($cargos['Engenheiro Civil']->cadastroReserva)->toBeTrue()
        ->and($cargos['Engenheiro Civil']->jornada)->toBe('20h')
        // "Ter concluído a 4ª Série do Ensino Fundamental".
        ->and($cargos['Vigilante']->escolaridade)->toBe(Escolaridade::Fundamental)
        // Requisito superior em TI, mesmo com "Técnico" no nome.
        ->and($cargos['Técnico em Informática']->escolaridade)->toBe(Escolaridade::Superior);
});

it('junta o nome quebrado em várias linhas e soma as vagas das sub-linhas de lotação (ESF)', function () {
    $data = parseObjetiva('objetiva_acs_sublinhas');
    $cargos = cargosPorNome($data);

    expect($data->cargos)->toHaveCount(46)
        ->and($cargos)->toHaveKeys(['Agente Comunitário de Saúde', 'Agente de Combate a Endemias', 'Técnico em enfermagem', 'Médico 40 horas'])
        ->and($cargos['Agente Comunitário de Saúde']->escolaridade)->toBe(Escolaridade::Medio)
        ->and($cargos['Agente Comunitário de Saúde']->cadastroReserva)->toBeTrue()
        ->and($cargos['Técnico em enfermagem']->escolaridade)->toBe(Escolaridade::Tecnico)
        ->and($cargos['Médico 40 horas']->salario?->base)->toBe(2074508);

    // Nenhuma lotação ("ESF - Centro") vazou para o nome.
    foreach (array_keys($cargos) as $nome) {
        expect($nome)->not->toContain('ESF');
    }
});

it('lê a célula centralizada na vertical (nome acima e abaixo da linha do valor)', function () {
    $cargos = cargosPorNome(parseObjetiva('objetiva_acs_centralizado'));

    expect($cargos)->toHaveCount(6)
        ->and($cargos)->toHaveKey('Agente Comunitário de Saúde - ACS');

    $acs = $cargos['Agente Comunitário de Saúde - ACS'];
    expect($acs->vagas)->toBe(3)   // "03+CR" numa das cinco ESFs
        ->and($acs->cadastroReserva)->toBeTrue()
        ->and($acs->salario?->base)->toBe(324200);
});

it('aceita cabeçalho "CH", grupo de prova, nota no fim, milhar com vírgula e reabertura das inscrições', function () {
    $data = parseObjetiva('objetiva_cangucu');
    $cargos = cargosPorNome($data);

    expect($data->cargos)->toHaveCount(52)
        ->and($cargos['Almoxarife']->jornada)->toBe('33h')
        // "G03(13)" depois da taxa.
        ->and($cargos['Fiscal Tributário']->escolaridade)->toBe(Escolaridade::Superior)
        ->and($cargos['Fiscal de Transporte Escolar']->escolaridade)->toBe(Escolaridade::Medio)
        // "1,737,55" no PDF.
        ->and($cargos['Operário Especializado']->salario?->base)->toBe(173755)
        // Nome em três linhas, ligado por "de".
        ->and($cargos)->toHaveKey('Mecânico Especializado de Máquina Pesada')
        ->and($cargos)->toHaveKey('Professor - Anos Iniciais do Ensino Fundamental')
        // "Curso de Formação específico em Técnicas de Cozinha" não é nível técnico.
        ->and($cargos['Cozinheiro']->escolaridade)->toBe(Escolaridade::Medio)
        ->and($cargos['Técnico em Enfermagem']->escolaridade)->toBe(Escolaridade::Tecnico)
        // Vale o "novo período" de inscrição.
        ->and($data->inscricaoInicio?->toDateString())->toBe('2026-10-20')
        ->and($data->inscricaoFim?->toDateString())->toBe('2026-11-11');
});

it('lê quadro com número da linha e sem coluna de taxa', function () {
    $cargos = cargosPorNome(parseObjetiva('objetiva_linhas_numeradas'));

    expect($cargos)->toHaveCount(2)
        ->and($cargos)->toHaveKeys([
            'Professor de Educação Básica/PEB I EI (Educação Infantil)',
            'Técnico de Educação Básica/Técnico de Apoio à Educação Básica',
        ]);

    $tecnico = $cargos['Técnico de Educação Básica/Técnico de Apoio à Educação Básica'];
    expect($tecnico->vagas)->toBe(76)
        ->and($tecnico->cadastroReserva)->toBeFalse()
        ->and($tecnico->escolaridade)->toBe(Escolaridade::Medio)   // Médio na modalidade Normal (Magistério)
        ->and($tecnico->salario?->base)->toBe(320627);
});

it('ignora as tabelas de provas (sem CHS) e mantém o quadro com "R$" das outras bancas', function () {
    $ivoti = (new EditalTextParser())->parse(fixtureContents('editais/ivoti_abertura.txt'), CarbonImmutable::parse('2026-09-20'));

    expect($ivoti->cargos)->toHaveCount(31);
});
