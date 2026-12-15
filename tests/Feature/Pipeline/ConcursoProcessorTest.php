<?php

declare(strict_types=1);

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\ProcessCollectedConcurso;
use App\Domain\Enums\ConcursoEventType;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\DataAuthority;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\Formacao;
use App\Domain\Normalization\SalaryInfo;
use App\Models\Banca;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\ConcursoEvent;
use App\Models\ConcursoVersion;
use Carbon\CarbonImmutable;

beforeEach(function () {
    seedReferenceData();
    $this->today = CarbonImmutable::parse('2026-11-11');
    $this->processor = app(ProcessCollectedConcurso::class);
    $this->pci = makeSource('App\\Infrastructure\\Sources\\Adapters\\Aggregators\\PciConcursosAdapter', ['slug' => 'pci']);
    $this->cnb = makeSource('App\\Infrastructure\\Sources\\Adapters\\Aggregators\\ConcursosNoBrasilAdapter', ['slug' => 'cnb']);
});

/** @param  array<string, mixed>  $overrides */
function rawConcurso(array $overrides = []): RawConcurso
{
    $defaults = [
        'url' => 'https://fonte.test/quedas',
        'titulo' => 'Prefeitura de Quedas do Iguaçu abre concurso',
        'orgaoNome' => 'Prefeitura de Quedas do Iguaçu',
        'uf' => 'PR',
        'municipioNome' => 'Quedas do Iguaçu',
        'esfera' => Esfera::Municipal,
        'tipo' => 'concurso_publico',
        'inscricaoInicio' => CarbonImmutable::parse('2026-10-24'),
        'inscricaoFim' => CarbonImmutable::parse('2026-11-25'),
        'cargos' => [
            new RawCargo('Analista de Sistemas', 2, escolaridade: Escolaridade::Superior, salario: new SalaryInfo(base: 650000, total: 650000)),
            new RawCargo('Auxiliar de Serviços Gerais', 5, escolaridade: Escolaridade::Fundamental, salario: new SalaryInfo(base: 200000, total: 200000)),
            new RawCargo('Agente Administrativo', 10, escolaridade: Escolaridade::Medio, salario: new SalaryInfo(base: 320000, total: 320000)),
        ],
    ];

    return new RawConcurso(...array_replace($defaults, $overrides));
}

it('cria concurso com cargos, município, status e evento de descoberta', function () {
    $result = $this->processor->process(rawConcurso(), $this->pci, 'hash-1', $this->today);
    $c = $result->concurso->fresh(['cargos', 'municipio', 'orgao']);

    expect($result->created)->toBeTrue()
        ->and($c->status)->toBe(ConcursoStatus::InscricoesAbertas)
        ->and($c->municipio?->nome)->toBe('Quedas do Iguaçu')
        ->and($c->orgao->nome_normalizado)->toBe('prefeitura de quedas do iguacu')
        ->and($c->cargos)->toHaveCount(3)
        ->and($c->vagas_total)->toBe(17)
        ->and($c->has_ti)->toBeTrue()
        ->and(ConcursoEvent::query()->where('concurso_id', $c->id)->pluck('type')->all())->toBe([ConcursoEventType::Descoberto])
        ->and(ConcursoVersion::query()->where('concurso_id', $c->id)->count())->toBe(1)
        ->and($c->sources()->count())->toBe(1);
});

it('aplica o filtro por cargo: só cargos médio/superior com salário >= R$ 4.000 passam', function () {
    $c = $this->processor->process(rawConcurso(), $this->pci, null, $this->today)->concurso->fresh('cargos');
    $status = $c->cargos->mapWithKeys(fn(Cargo $x) => [$x->nome => $x->getAttribute('filter_status')])->sortKeys()->all();

    expect($status)->toBe([
        'Agente Administrativo' => 'no_match',       // R$ 3.200
        'Analista de Sistemas' => 'match',
        'Auxiliar de Serviços Gerais' => 'no_match', // fundamental
    ])
        ->and($c->matches_filter)->toBeTrue()
        ->and($c->has_a_confirmar)->toBeFalse();
});

it('não deixa entrar concurso cujo teto salarial está abaixo do mínimo', function () {
    $raw = rawConcurso([
        'cargos' => [new RawCargo('Professor', 3), new RawCargo('Agente', 2)],
        'escolaridades' => [Escolaridade::Superior],
        'salarioFaixa' => new SalaryInfo(min: 250000, max: 380000),
    ]);
    $c = $this->processor->process($raw, $this->pci, null, $this->today)->concurso->fresh('cargos');

    expect($c->cargos->pluck('salario_estimado')->unique()->all())->toBe([true])
        ->and($c->matches_filter)->toBeFalse()
        ->and($c->has_a_confirmar)->toBeFalse();
});

it('manda para a aba "a confirmar" quando o teto salarial não permite decidir', function () {
    $raw = rawConcurso([
        'cargos' => [new RawCargo('Analista Administrativo', 2), new RawCargo('Advogado', 1)],
        'escolaridades' => [Escolaridade::Superior],
        'salarioFaixa' => new SalaryInfo(min: 223601, max: 540369),
    ]);
    $c = $this->processor->process($raw, $this->pci, null, $this->today)->concurso->fresh('cargos');
    $status = $c->cargos->mapWithKeys(fn(Cargo $x) => [$x->nome => $x->getAttribute('filter_status')])->all();

    expect($c->matches_filter)->toBeFalse()
        ->and($c->has_a_confirmar)->toBeTrue()
        ->and($c->review_reasons)->toContain('salario_desconhecido')
        ->and($status['Analista Administrativo'])->toBe('a_confirmar')
        // Advogado exige formação específica (Direito): fora, mesmo com salário desconhecido
        ->and($status['Advogado'])->toBe('no_match')
        ->and($c->cargos->firstWhere('nome', 'Advogado')->formacao)->toBe(Formacao::Especifica);
});

it('aceita só superior de TI ou de qualquer área, e médio sem curso específico', function () {
    $sal = new SalaryInfo(base: 600000, total: 600000);
    $raw = rawConcurso(['cargos' => [
        new RawCargo('Analista de Sistemas', 1, escolaridade: Escolaridade::Superior, salario: $sal),
        new RawCargo('Analista Administrativo', 1, escolaridade: Escolaridade::Superior, salario: $sal),
        new RawCargo('Médico Clínico Geral', 1, escolaridade: Escolaridade::Superior, salario: $sal),
        new RawCargo('Professor de Matemática', 1, escolaridade: Escolaridade::Superior, salario: $sal),
        new RawCargo('Engenheiro Civil', 1, escolaridade: Escolaridade::Superior, salario: $sal),
        new RawCargo('Agente Administrativo', 1, escolaridade: Escolaridade::Medio, salario: $sal),
        new RawCargo('Técnico em Contabilidade', 1, escolaridade: Escolaridade::Tecnico, salario: $sal),
        new RawCargo('Técnico em Enfermagem', 1, escolaridade: Escolaridade::Tecnico, salario: $sal),
        new RawCargo('Analista Legislativo', 1, escolaridade: Escolaridade::Superior, salario: $sal),
        new RawCargo('Fiscal de Tributos', 1, escolaridade: Escolaridade::Superior, salario: $sal, formacao: null),
        new RawCargo('Analista de Controle', 1, escolaridade: Escolaridade::Superior, salario: $sal, formacao: Formacao::QualquerArea),
    ]]);
    $c = $this->processor->process($raw, $this->pci, null, $this->today)->concurso->fresh('cargos');
    $status = $c->cargos->mapWithKeys(fn(Cargo $x) => [$x->nome => $x->getAttribute('filter_status')])->sortKeys()->all();

    expect($status)->toBe([
        'Agente Administrativo' => 'match',          // médio, sem formação específica
        'Analista Administrativo' => 'match',        // superior, qualquer área
        'Analista Legislativo' => 'a_confirmar',     // superior, formação não identificada
        'Analista de Controle' => 'match',           // fonte declarou "qualquer área"
        'Analista de Sistemas' => 'match',           // TI
        'Engenheiro Civil' => 'no_match',
        'Fiscal de Tributos' => 'match',
        'Médico Clínico Geral' => 'no_match',
        'Professor de Matemática' => 'no_match',
        'Técnico em Contabilidade' => 'no_match',     // médio técnico específico
        'Técnico em Enfermagem' => 'match',          // área prioritária, como TI
    ]);
});

it('com um único cargo, a faixa do concurso é a do cargo', function () {
    $raw = rawConcurso([
        'cargos' => [new RawCargo('Analista de Sistemas', 2)],
        'escolaridades' => [Escolaridade::Superior],
        'salarioFaixa' => new SalaryInfo(max: 503778),
    ]);
    $c = $this->processor->process($raw, $this->pci, null, $this->today)->concurso->fresh('cargos');

    expect($c->cargos->first()->salario_estimado)->toBeFalse()
        ->and($c->cargos->first()->getAttribute('filter_status'))->toBe('match');
});

it('cria cargo genérico quando a fonte não lista os cargos', function () {
    $raw = rawConcurso(['cargos' => [], 'escolaridades' => [Escolaridade::Medio, Escolaridade::Superior], 'salarioFaixa' => new SalaryInfo(max: 1411718)]);
    $c = $this->processor->process($raw, $this->pci, null, $this->today)->concurso->fresh('cargos');

    expect($c->cargos)->toHaveCount(1)
        ->and($c->cargos->first()->nome)->toBe('Vários cargos')
        ->and($c->cargos->first()->escolaridade)->toBe(Escolaridade::Superior)
        ->and($c->review_reasons)->toContain('cargos_nao_identificados');

    // Quando os cargos chegam, o genérico sai.
    $this->processor->process(rawConcurso(['cargos' => [new RawCargo('Contador', 1)]]), $this->pci, null, $this->today);
    expect($c->cargos()->pluck('nome')->all())->toBe(['Contador']);
});

it('não grava como cargo a taxa, o título de seção nem o nível sozinho', function () {
    // CRO PR: a notícia listava as taxas junto com os cargos.
    $raw = rawConcurso(['cargos' => [
        new RawCargo('Fiscal', 1),
        new RawCargo('R$ 100,00 para cargos de nível superior'),
        new RawCargo('R$ 70,00 para cargos de nível médio'),
        new RawCargo('Requisitos'),
        new RawCargo('Nível Superior'),
    ]]);
    $c = $this->processor->process($raw, $this->pci, null, $this->today)->concurso->fresh('cargos');

    expect($c->cargos->pluck('nome')->all())->toBe(['Fiscal']);

    // Só lixo na lista: fica o cargo genérico.
    $only = rawConcurso(['url' => 'https://fonte.test/outro', 'orgaoNome' => 'Prefeitura de Cascavel', 'municipioNome' => 'Cascavel',
        'cargos' => [new RawCargo('Prova objetiva'), new RawCargo('R$ 3.952')]]);
    $c2 = $this->processor->process($only, $this->pci, null, $this->today)->concurso->fresh('cargos');
    expect($c2->cargos->pluck('nome')->all())->toBe(['Vários cargos']);
});

it('não duplica o cargo escrito com sigla numa fonte e por extenso na outra', function () {
    // CRO PR: "Analista de Conteúdo e IA" numa coleta, "... e Inteligência Artificial" na seguinte.
    $raw = rawConcurso(['cargos' => [new RawCargo('Analista de Conteúdo e IA', 1)]]);
    $this->processor->process($raw, $this->pci, null, $this->today);
    $again = rawConcurso(['cargos' => [new RawCargo('Analista de Conteúdo e Inteligência Artificial', 2)]]);
    $c = $this->processor->process($again, $this->pci, null, $this->today)->concurso->fresh('cargos');

    expect($c->cargos)->toHaveCount(1)
        ->and($c->cargos->first()->vagas)->toBe(2);
});

it('deduplica o mesmo concurso vindo de duas fontes', function () {
    $this->processor->process(rawConcurso(), $this->pci, null, $this->today);
    $second = $this->processor->process(rawConcurso([
        'url' => 'https://outra.test/concurso-quedas',
        'orgaoNome' => 'PMQI - Prefeitura Municipal de Quedas do Iguaçu - PR',
        'cargos' => [new RawCargo('Analista de Sistemas', 2), new RawCargo('Psicólogo', 8)],
    ]), $this->cnb, null, $this->today);

    expect($second->created)->toBeFalse()
        ->and(Concurso::query()->count())->toBe(1)
        ->and($second->concurso->sources()->count())->toBe(2)
        ->and($second->concurso->cargos()->count())->toBe(4)
        ->and(collect($second->events)->pluck('type')->all())->toContain(ConcursoEventType::NovaFonte);
});

it('ignora a data de prova anterior ao fim das inscrições (erro de digitação da fonte)', function () {
    $this->processor->process(rawConcurso(['dataProva' => CarbonImmutable::parse('2027-01-17')]), $this->pci, null, $this->today);
    // A outra fonte escreve o ano errado: prova em janeiro de 2026, com inscrições até novembro de 2026.
    $second = $this->processor->process(rawConcurso([
        'url' => 'https://outra.test/concurso-quedas',
        'dataProva' => CarbonImmutable::parse('2026-01-17'),
    ]), $this->cnb, null, $this->today);

    expect($second->concurso->fresh()->data_prova?->toDateString())->toBe('2027-01-17')
        ->and($second->concurso->fresh()->status)->toBe(ConcursoStatus::InscricoesAbertas);
});

it('não junta concurso público com processo seletivo do mesmo órgão', function () {
    $this->processor->process(rawConcurso(), $this->pci, null, $this->today);
    $this->processor->process(rawConcurso(['url' => 'https://fonte.test/pss', 'tipo' => 'processo_seletivo', 'titulo' => 'PSS']), $this->pci, null, $this->today);

    expect(Concurso::query()->count())->toBe(2);
});

it('não junta editais diferentes do mesmo órgão', function () {
    $this->processor->process(rawConcurso(['numeroEdital' => '01/2026']), $this->pci, null, $this->today);
    $this->processor->process(rawConcurso(['url' => 'https://fonte.test/outro', 'numeroEdital' => '02/2026']), $this->pci, null, $this->today);

    expect(Concurso::query()->count())->toBe(2);
});

it('não junta municípios de nome parecido, mas junta "Município de" com "Prefeitura de"', function () {
    $objetiva = makeSource('App\\Infrastructure\\Sources\\Adapters\\Bancas\\ObjetivaAdapter', ['slug' => 'objetiva', 'tipo' => 'banca']);
    $municipio = fn(string $nome, string $url, $source) => $this->processor->process(rawConcurso([
        'url' => $url, 'titulo' => "{$nome}/RS - Concurso Público 001/2026", 'orgaoNome' => $nome, 'uf' => 'RS',
        'municipioNome' => null, 'numeroEdital' => '001/2026', 'cargos' => [],
    ]), $source, null, $this->today);

    $xingu = $municipio('Município de Novo Xingu', 'https://banca.test/2622', $objetiva);
    $cabrais = $municipio('Município de Novo Cabrais', 'https://banca.test/2628', $objetiva);
    $xinguPci = $municipio('Prefeitura de Novo Xingu', 'https://pci.test/novo-xingu', $this->pci);

    expect($cabrais->created)->toBeTrue()
        ->and($xinguPci->created)->toBeFalse()
        ->and($xinguPci->concurso->id)->toBe($xingu->concurso->id)
        ->and(Concurso::query()->count())->toBe(2);
});

it('junta o mesmo concurso estadual com o órgão por extenso e pela sigla', function () {
    // Concurso Unificado do MA: o PCI escreveu o órgão por extenso, o Concursos no Brasil pela sigla.
    $estadual = fn(string $orgao, string $url, $source, array $extra = []) => $this->processor->process(rawConcurso([
        'url' => $url, 'titulo' => "{$orgao} abre concurso", 'orgaoNome' => $orgao, 'uf' => 'MA', 'municipioNome' => null,
        'esfera' => Esfera::Estadual, 'inscricaoInicio' => null, 'inscricaoFim' => null, 'cargos' => [],
        'dataProva' => CarbonImmutable::parse('2027-04-04'), 'salarioFaixa' => new SalaryInfo(min: 163176, max: 1495078), ...$extra,
    ]), $source, null, $this->today);

    $pci = $estadual('Secretaria de Estado da Administração', 'https://pci.test/sead-ma', $this->pci, ['inscricaoFim' => CarbonImmutable::parse('2026-12-14')]);
    $cnb = $estadual('SEAD MA', 'https://cnb.test/unificado-ma', $this->cnb, ['numeroEdital' => '01/2026']);
    $outro = $estadual('SEAD MA', 'https://cnb.test/outro', $this->cnb, ['dataProva' => CarbonImmutable::parse('2027-05-09')]);

    expect($cnb->created)->toBeFalse()
        ->and($cnb->concurso->id)->toBe($pci->concurso->id)
        ->and($outro->created)->toBeTrue();
});

it('notícia antiga não desfaz a nova: duas notícias da mesma fonte param de alternar', function () {
    // Ministério da Saúde: a notícia de agosto diz 759 vagas; a de novembro, 300. A reverificação
    // diária reprocessava as duas e o número alternava todo dia (com alerta para quem favoritou).
    $nova = fn() => $this->processor->process(rawConcurso([
        'url' => 'https://cnb.test/nov', 'vagasTotal' => 300, 'dataProva' => null, 'publishedAt' => CarbonImmutable::parse('2026-11-12'),
    ]), $this->cnb, null, $this->today);
    $antiga = fn() => $this->processor->process(rawConcurso([
        'url' => 'https://cnb.test/ago', 'vagasTotal' => 759, 'dataProva' => CarbonImmutable::parse('2027-01-17'),
        'publishedAt' => CarbonImmutable::parse('2026-08-05'),
    ]), $this->cnb, null, $this->today);

    $c = $nova()->concurso;
    $antiga();
    foreach (range(1, 2) as $_) { // duas reverificações diárias
        $nova();
        $antiga();
    }

    $c->refresh();
    expect($c->vagas_total)->toBe(300)
        // O que só a notícia antiga traz ainda entra.
        ->and($c->data_prova?->toDateString())->toBe('2027-01-17')
        ->and($c->latest_news_at?->toDateString())->toBe('2026-11-12')
        ->and(ConcursoEvent::query()->where('concurso_id', $c->id)->where('type', ConcursoEventType::VagasAlteradas)->count())->toBe(0);
});

it('não junta duas páginas da mesma banca sem número de edital', function () {
    $laSalle = makeSource('App\\Infrastructure\\Sources\\Adapters\\Bancas\\LaSalleAdapter', ['slug' => 'la-salle', 'tipo' => 'banca']);
    $esteio = fn(string $url) => $this->processor->process(rawConcurso([
        'url' => $url, 'titulo' => 'Concurso Prefeitura Municipal de Esteio', 'orgaoNome' => 'Prefeitura Municipal de Esteio',
        'uf' => 'RS', 'municipioNome' => null, 'inscricaoInicio' => null, 'inscricaoFim' => null, 'cargos' => [],
    ]), $laSalle, null, $this->today);

    $edital2 = $esteio('https://banca.test/esteio0226/');
    $edital1 = $esteio('https://banca.test/esteio0126/');
    $deNovo = $esteio('https://banca.test/esteio0226/');

    expect($edital1->created)->toBeTrue()
        ->and($deNovo->concurso->id)->toBe($edital2->concurso->id)
        ->and(Concurso::query()->count())->toBe(2);
});

it('fonte não acrescenta cargos a uma lista lida do edital, só completa os que já existem', function () {
    $edital = $this->processor->process(rawConcurso([
        'cargos' => [new RawCargo('Professor Ciências', 1, escolaridade: Escolaridade::Superior)],
    ]), $this->pci, null, $this->today, DataAuthority::Edital);
    $this->processor->process(rawConcurso([
        'cargos' => [new RawCargo('Professor de Ciências', 2), new RawCargo('Professor Ciências', 5, jornada: '40h')],
    ]), $this->pci, null, $this->today);

    $cargos = $edital->concurso->cargos()->get();
    expect($cargos->pluck('nome')->all())->toBe(['Professor Ciências'])
        ->and($cargos->first()->vagas)->toBe(1)
        ->and($cargos->first()->jornada)->toBe('40h');
});

it('detecta prorrogação de inscrições e gera evento', function () {
    $this->processor->process(rawConcurso(), $this->pci, null, $this->today);
    $result = $this->processor->process(rawConcurso(['inscricaoFim' => CarbonImmutable::parse('2026-12-05')]), $this->pci, null, $this->today);

    $evento = collect($result->events)->firstWhere('type', ConcursoEventType::DatasInscricaoAlteradas);
    expect($evento)->not->toBeNull()
        ->and($evento->payload['para']['fim'])->toBe('2026-12-05')
        ->and(ConcursoVersion::query()->count())->toBe(2);
});

it('gera eventos quando um previsto publica edital e abre inscrições', function () {
    $previsto = rawConcurso(['statusHint' => ConcursoStatus::Previsto, 'inscricaoInicio' => null, 'inscricaoFim' => null, 'cargos' => []]);
    $first = $this->processor->process($previsto, $this->pci, null, $this->today);
    expect($first->concurso->status)->toBe(ConcursoStatus::Previsto);

    $result = $this->processor->process(rawConcurso(), $this->pci, null, $this->today);
    $types = collect($result->events)->pluck('type')->all();

    expect($result->concurso->status)->toBe(ConcursoStatus::InscricoesAbertas)
        ->and($types)->toContain(ConcursoEventType::StatusAlterado, ConcursoEventType::EditalPublicado, ConcursoEventType::InscricoesAbertas);
});

it('não regride status e é idempotente', function () {
    $this->processor->process(rawConcurso(), $this->pci, null, $this->today);
    // Fonte atrasada dizendo "previsto": não volta o status.
    $again = $this->processor->process(rawConcurso(['statusHint' => ConcursoStatus::Previsto, 'inscricaoInicio' => null, 'inscricaoFim' => null]), $this->pci, null, $this->today);
    $same = $this->processor->process(rawConcurso(), $this->pci, null, $this->today);

    expect($again->concurso->status)->toBe(ConcursoStatus::InscricoesAbertas)
        ->and($same->events)->toBe([])
        ->and($same->changed)->toBeFalse();
});

it('registra retificação publicada para concurso existente', function () {
    $this->processor->process(rawConcurso(), $this->pci, null, $this->today);
    $result = $this->processor->process(rawConcurso([
        'url' => 'https://fonte.test/quedas-retifica', 'retificacao' => true, 'titulo' => 'Quedas do Iguaçu retifica edital',
    ]), $this->pci, null, $this->today);

    expect(collect($result->events)->pluck('type')->all())->toContain(ConcursoEventType::Retificacao);
});

it('identifica a banca pelo domínio citado no texto', function () {
    $raw = rawConcurso(['texto' => 'As inscrições devem ser feitas pelo site www.consulpam.com.br até o prazo.']);
    $c = $this->processor->process($raw, $this->pci, null, $this->today)->concurso;

    expect($c->banca_id)->toBe(Banca::query()->where('sigla', 'CONSULPAM')->value('id'));
});

it('acha o concurso pela busca textual depois de processado', function () {
    $this->processor->process(rawConcurso(), $this->pci, null, $this->today);

    expect(Concurso::query()->search('analista sistemas quedas')->count())->toBe(1);
});
