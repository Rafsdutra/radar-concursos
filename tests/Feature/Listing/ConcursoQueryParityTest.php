<?php

declare(strict_types=1);

use App\Application\Filtering\FilterFacts;
use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\FaixaSalarialModo;
use App\Domain\Enums\Formacao;
use App\Domain\Enums\SalarioCampo;
use App\Domain\Filtering\CargoFilter;
use App\Domain\Filtering\FilterCriteria;
use App\Domain\Filtering\FilterResult;
use App\Infrastructure\Persistence\ConcursoListingQuery;
use App\Models\Cargo;
use App\Models\Concurso;
use App\Models\Orgao;
use Database\Seeders\UfSeeder;

/**
 * O filtro por cargo existe em PHP (CargoFilter, usado na classificação) e em SQL
 * (ConcursoListingQuery, usado na listagem). Este teste garante que os dois concordam.
 */
beforeEach(function () {
    $this->seed(UfSeeder::class);

    $mk = function (array $concurso, array $cargo): void {
        $orgao = Orgao::factory()->create(['uf' => $concurso['uf'] ?? 'PR', 'esfera' => $concurso['esfera'] ?? Esfera::Municipal]);
        $c = Concurso::factory()->for($orgao)->create(['status' => ConcursoStatus::InscricoesAbertas, ...$concurso]);
        Cargo::factory()->for($c)->create($cargo);
    };

    $sal = fn(?int $base, ?int $total = null, ?int $min = null, ?int $max = null, bool $est = false) => [
        'salario_base' => $base, 'remuneracao_total' => $total ?? $base, 'salario_min' => $min, 'salario_max' => $max, 'salario_estimado' => $est,
    ];

    $qa = ['formacao' => Formacao::QualquerArea];

    // Uma variedade de casos de borda (salário × formação × local × escolaridade)
    $mk(['uf' => 'PR'], ['nome' => 'Analista de Sistemas', 'is_ti' => true, 'formacao' => Formacao::Ti, 'escolaridade' => Escolaridade::Superior, ...$sal(650000)]);
    $mk(['uf' => 'SC'], ['nome' => 'Agente', 'escolaridade' => Escolaridade::Medio, ...$qa, ...$sal(320000)]);
    $mk(['uf' => 'RS'], ['nome' => 'Técnico Administrativo', 'escolaridade' => Escolaridade::Tecnico, ...$qa, ...$sal(450000)]);
    $mk(['uf' => 'MA'], ['nome' => 'Gari', 'escolaridade' => Escolaridade::Fundamental, ...$qa, ...$sal(500000)]);
    $mk(['uf' => 'SP'], ['nome' => 'Analista SP', 'escolaridade' => Escolaridade::Superior, ...$qa, ...$sal(900000)]);
    $mk(['uf' => 'PR'], ['nome' => 'Base baixa total alta', 'escolaridade' => Escolaridade::Superior, ...$qa, ...$sal(350000, 480000)]);
    $mk(['uf' => 'PR'], ['nome' => 'Faixa', 'escolaridade' => Escolaridade::Superior, ...$qa, ...$sal(null, null, 300000, 520000)]);
    $mk(['uf' => 'SC'], ['nome' => 'Estimado alto', 'escolaridade' => Escolaridade::Superior, ...$qa, ...$sal(null, null, 200000, 900000, true)]);
    $mk(['uf' => 'SC'], ['nome' => 'Estimado baixo', 'escolaridade' => Escolaridade::Superior, ...$qa, ...$sal(null, null, 200000, 350000, true)]);
    $mk(['uf' => 'RS'], ['nome' => 'Sem salário', 'escolaridade' => null, ...$qa, ...$sal(null)]);
    $mk(['uf' => null, 'esfera' => Esfera::Federal], ['nome' => 'Recenseador', 'escolaridade' => Escolaridade::Medio, ...$qa, ...$sal(400000)]);
    $mk(['uf' => 'PR', 'esfera' => Esfera::Estadual], ['nome' => 'Escrivão', 'escolaridade' => Escolaridade::Superior, ...$qa, ...$sal(800000)]);
    // Formação
    $mk(['uf' => 'PR'], ['nome' => 'Técnico de Enfermagem I', 'is_tec_enfermagem' => true, 'escolaridade' => Escolaridade::Tecnico, 'formacao' => Formacao::TecnicoEnfermagem, ...$sal(250000)]);
    $mk(['uf' => 'RS'], ['nome' => 'Técnico em Enfermagem Socorrista', 'is_tec_enfermagem' => true, 'escolaridade' => Escolaridade::Tecnico, 'formacao' => Formacao::TecnicoEnfermagem, ...$sal(null, null, 180000, 300000, true)]);
    $mk(['uf' => 'RS'], ['nome' => 'Técnico em Radiologia', 'escolaridade' => Escolaridade::Tecnico, 'formacao' => Formacao::Especifica, ...$sal(450000)]);
    $mk(['uf' => 'PR'], ['nome' => 'Médico Clínico', 'escolaridade' => Escolaridade::Superior, 'formacao' => Formacao::Especifica, ...$sal(1500000)]);
    $mk(['uf' => 'SC'], ['nome' => 'Técnico em Enfermagem', 'is_tec_enfermagem' => true, 'escolaridade' => Escolaridade::Tecnico, 'formacao' => Formacao::TecnicoEnfermagem, ...$sal(450000)]);
    $mk(['uf' => 'RS'], ['nome' => 'Analista Legislativo', 'escolaridade' => Escolaridade::Superior, 'formacao' => null, ...$sal(700000)]);
    $mk(['uf' => 'RS'], ['nome' => 'Analista Judiciário', 'escolaridade' => Escolaridade::Superior, 'formacao' => null, ...$sal(300000)]);
    $mk(['uf' => 'MA'], ['nome' => 'Vários cargos', 'escolaridade' => Escolaridade::Superior, 'formacao' => null, ...$sal(null, null, null, 800000, true)]);
});

/** @return list<int> */
function phpIds(FilterCriteria $criteria, FilterResult $wanted): array
{
    $filter = app(CargoFilter::class);

    return Concurso::query()->with('cargos')->get()
        ->filter(function (Concurso $c) use ($filter, $criteria, $wanted) {
            $results = $c->cargos->map(fn(Cargo $cargo) => $filter->evaluate(FilterFacts::cargo($cargo), FilterFacts::concurso($c), $criteria));

            return $wanted === FilterResult::Match
                ? $results->contains(FilterResult::Match)
                : $results->contains(FilterResult::AConfirmar) && ! $results->contains(FilterResult::Match);
        })
        ->pluck('id')->sort()->values()->all();
}

/** @return list<int> */
function sqlIds(FilterCriteria $criteria, string $tab): array
{
    return app(ConcursoListingQuery::class)->build(['tab' => $tab, 'status' => ['todos']], $criteria)
        ->pluck('concursos.id')->sort()->values()->all();
}

it('SQL e PHP concordam no filtro por cargo', function (FilterCriteria $criteria) {
    expect(sqlIds($criteria, ConcursoListingQuery::TAB_PADRAO))->toBe(phpIds($criteria, FilterResult::Match))
        ->and(sqlIds($criteria, ConcursoListingQuery::TAB_DESCONHECIDO))->toBe(phpIds($criteria, FilterResult::AConfirmar));
})->with([
    'padrão' => fn() => FilterCriteria::defaults(),
    'salário base' => fn() => new FilterCriteria(salarioCampo: SalarioCampo::SalarioBase),
    'faixa pelo mínimo' => fn() => new FilterCriteria(faixaModo: FaixaSalarialModo::Minimo),
    'só áreas prioritárias' => fn() => new FilterCriteria(apenasPrioritarios: true),
    'só superior, só estadual' => fn() => new FilterCriteria(escolaridades: [Escolaridade::Superior], esferas: [Esfera::Estadual]),
    'sem salário mínimo' => fn() => new FilterCriteria(salarioMinimoCentavos: 0),
    'sem aba de desconhecido' => fn() => new FilterCriteria(incluirAConfirmar: false),
    'palavra-chave' => fn() => new FilterCriteria(palavrasChave: ['analista']),
    'só PR' => fn() => new FilterCriteria(ufs: ['PR']),
    'aceita formação específica' => fn() => new FilterCriteria(formacoes: [Formacao::QualquerArea, Formacao::Ti, Formacao::Especifica]),
    'com exceção' => fn() => new FilterCriteria(formacoesExcecoes: ['técnico em radiologia']),
    'sem técnico em enfermagem' => fn() => new FilterCriteria(formacoes: [Formacao::QualquerArea, Formacao::Ti]),
    'só TI como formação' => fn() => new FilterCriteria(formacoes: [Formacao::Ti]),
]);

it('aceita técnico em enfermagem (sem salário mínimo) e descarta formação específica', function () {
    $names = fn(string $tab) => Concurso::query()->whereIn('id', sqlIds(FilterCriteria::defaults(), $tab))
        ->with('cargos')->get()->flatMap->cargos->pluck('nome')->all();

    expect($names(ConcursoListingQuery::TAB_PADRAO))->toContain('Técnico em Enfermagem', 'Técnico de Enfermagem I', 'Técnico em Enfermagem Socorrista', 'Analista de Sistemas', 'Escrivão')
        ->not->toContain('Médico Clínico')
        ->not->toContain('Técnico em Radiologia')
        ->and($names(ConcursoListingQuery::TAB_DESCONHECIDO))->toContain('Analista Legislativo', 'Vários cargos')
        ->not->toContain('Analista Judiciário'); // salário conhecido abaixo do mínimo reprova mesmo sem formação
});

it('tem casos nas duas abas com os critérios padrão (o teste de paridade não é vazio)', function () {
    expect(sqlIds(FilterCriteria::defaults(), ConcursoListingQuery::TAB_PADRAO))->not->toBeEmpty()
        ->and(sqlIds(FilterCriteria::defaults(), ConcursoListingQuery::TAB_DESCONHECIDO))->not->toBeEmpty();
});
