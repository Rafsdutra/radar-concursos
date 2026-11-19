<?php

declare(strict_types=1);

use App\Domain\Concursos\Bancas\BancaCandidate;
use App\Domain\Concursos\Bancas\BancaMatcher;
use App\Domain\Concursos\Dedup\DuplicateCandidate;
use App\Domain\Concursos\Dedup\DuplicatePolicy;
use App\Domain\Concursos\Dedup\IncomingConcurso;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->policy = new DuplicatePolicy();
    $this->fim = CarbonImmutable::parse('2026-11-25');
});

it('reconhece o mesmo concurso vindo de outra fonte', function () {
    $incoming = new IncomingConcurso('concurso_publico', null, $this->fim, ['analista de sistemas', 'psicologo']);
    $candidate = new DuplicateCandidate(7, 0.95, 'concurso_publico', null, $this->fim, ['analista de sistemas']);

    expect($this->policy->best($incoming, [$candidate])?->concursoId)->toBe(7);
});

it('separa concurso público de processo seletivo do mesmo órgão', function () {
    $incoming = new IncomingConcurso('processo_seletivo', null, $this->fim);
    $candidate = new DuplicateCandidate(7, 1.0, 'concurso_publico', null, $this->fim);

    expect($this->policy->best($incoming, [$candidate]))->toBeNull();
});

it('separa editais diferentes e períodos muito distantes', function () {
    $edital1 = new DuplicateCandidate(1, 1.0, 'concurso_publico', '01/2026', $this->fim);
    $distante = new DuplicateCandidate(2, 1.0, 'concurso_publico', null, $this->fim->addDays(90));

    expect($this->policy->best(new IncomingConcurso('concurso_publico', '02/2026', $this->fim), [$edital1]))->toBeNull()
        ->and($this->policy->best(new IncomingConcurso('concurso_publico', null, $this->fim), [$distante]))->toBeNull();
});

it('não junta prefeituras ou câmaras de lugares diferentes, mesmo com nomes parecidos', function (string $chegou, string $existente, bool $junta) {
    $incoming = new IncomingConcurso('concurso_publico', '01/2026', $this->fim, orgaoKey: $chegou);
    $candidate = new DuplicateCandidate(1, 0.9, 'concurso_publico', '1/2026', $this->fim, orgaoKey: $existente);

    expect($this->policy->best($incoming, [$candidate]) !== null)->toBe($junta);
})->with([
    'outro município' => ['prefeitura de novo xingu', 'prefeitura de novo cabrais', false],
    'nome contido' => ['prefeitura de sao jose', 'prefeitura de sao jose dos pinhais', false],
    'câmara × prefeitura' => ['camara de esteio', 'prefeitura de esteio', false],
    'mesmo município' => ['prefeitura de novo xingu', 'prefeitura de novo xingu', true],
    'órgão não municipal' => ['fundacao hospital centenario', 'fundacao hospital centenario sao leopoldo', true],
]);

it('não junta duas páginas da mesma banca, mas junta a banca com outra fonte', function () {
    $incoming = new IncomingConcurso('concurso_publico', null, null, orgaoKey: 'prefeitura de esteio', exclusiveSourceId: 7);
    $daMesmaBanca = new DuplicateCandidate(1, 1.0, 'concurso_publico', orgaoKey: 'prefeitura de esteio', sourceIds: [7, 15]);
    $deAgregador = new DuplicateCandidate(2, 1.0, 'concurso_publico', orgaoKey: 'prefeitura de esteio', sourceIds: [3]);

    expect($this->policy->best($incoming, [$daMesmaBanca]))->toBeNull()
        ->and($this->policy->best($incoming, [$daMesmaBanca, $deAgregador])?->concursoId)->toBe(2);
});

it('órgão escrito de outro jeito casa pela assinatura: mesma prova e mesmo teto salarial', function () {
    $prova = CarbonImmutable::parse('2027-04-04');
    $incoming = new IncomingConcurso('concurso_publico', '01/2026', orgaoKey: 'sead', dataProva: $prova, salarioFaixaMax: 1495078);
    $mesmo = new DuplicateCandidate(1, 0.1, 'concurso_publico', orgaoKey: 'secretaria de estado da administracao', dataProva: $prova, salarioFaixaMax: 1495078);

    expect($this->policy->best($incoming, [$mesmo])?->concursoId)->toBe(1);
});

it('a assinatura também vale com a mesma prova e o mesmo edital, quando o teto não bate', function () {
    // Gran Cursos leu "até R$ 14,9 mil" como faixa; o PCI tinha R$ 14.950,78.
    $prova = CarbonImmutable::parse('2027-04-04');
    $incoming = new IncomingConcurso('concurso_publico', '01/2026', orgaoKey: 'unificado maranhao', dataProva: $prova, salarioFaixaMax: 163176);
    $mesmo = new DuplicateCandidate(1, 0.1, 'concurso_publico', '1/2026', orgaoKey: 'secretaria de estado da administracao', dataProva: $prova, salarioFaixaMax: 1495078);
    $semEdital = new DuplicateCandidate(2, 0.1, 'concurso_publico', null, orgaoKey: 'secretaria de estado da educacao', dataProva: $prova, salarioFaixaMax: 383625);

    expect($this->policy->best($incoming, [$mesmo])?->concursoId)->toBe(1)
        ->and($this->policy->best($incoming, [$semEdital]))->toBeNull();
});

it('sem a assinatura completa, órgão pouco parecido não casa; e os vetos continuam valendo', function () {
    $prova = CarbonImmutable::parse('2027-04-04');
    $incoming = new IncomingConcurso('concurso_publico', '01/2026', orgaoKey: 'sead', dataProva: $prova, salarioFaixaMax: 1495078);
    $candidato = fn(array $o) => new DuplicateCandidate(...[
        'concursoId' => 1, 'orgaoSimilarity' => 0.1, 'tipo' => 'concurso_publico', 'orgaoKey' => 'secretaria de estado da administracao',
        'dataProva' => $prova, 'salarioFaixaMax' => 1495078, ...$o,
    ]);

    expect($this->policy->best($incoming, [$candidato(['dataProva' => $prova->addDay()])]))->toBeNull()
        ->and($this->policy->best($incoming, [$candidato(['salarioFaixaMax' => 1495000])]))->toBeNull()
        ->and($this->policy->best($incoming, [$candidato(['dataProva' => null])]))->toBeNull()
        ->and($this->policy->best($incoming, [$candidato(['numeroEdital' => '02/2026'])]))->toBeNull()
        ->and($this->policy->best($incoming, [$candidato(['tipo' => 'processo_seletivo'])]))->toBeNull()
        ->and($this->policy->best(
            new IncomingConcurso('concurso_publico', orgaoKey: 'sead', dataProva: $prova, salarioFaixaMax: 1495078, exclusiveSourceId: 7),
            [$candidato(['sourceIds' => [7]])],
        ))->toBeNull();
});

it('escolhe o candidato com maior pontuação', function () {
    $incoming = new IncomingConcurso('concurso_publico', '05/2026', $this->fim, ['contador']);
    $fraco = new DuplicateCandidate(1, 0.6, 'concurso_publico', null, null, ['medico']);
    $forte = new DuplicateCandidate(2, 0.9, 'concurso_publico', '5/2026', $this->fim, ['contador']);

    expect($this->policy->best($incoming, [$fraco, $forte])?->concursoId)->toBe(2);
});

it('identifica a banca pelo domínio, pelo nome alternativo ou pela sigla', function (string $texto, array $links, ?int $esperado) {
    $bancas = [
        new BancaCandidate(1, 'Consulpam', 'CONSULPAM', 'https://www.consulpam.com.br'),
        new BancaCandidate(2, 'Fundação Getulio Vargas', 'FGV', 'https://conhecimento.fgv.br/concursos', ['fundacao getulio vargas']),
        new BancaCandidate(3, 'Fundatec', 'FUNDATEC', 'https://www.fundatec.org.br'),
    ];

    expect((new BancaMatcher())->match($texto, $links, $bancas)?->id)->toBe($esperado);
})->with([
    'domínio no texto' => ['Inscrições pelo site www.consulpam.com.br', [], 1],
    'domínio no link' => ['Veja o edital', ['https://conhecimento.fgv.br/concursos/x'], 2],
    'nome alternativo' => ['organizado pela Fundação Getulio Vargas', [], 2],
    'sigla' => ['banca: FUNDATEC', [], 3],
    'nenhuma' => ['banca a definir', [], null],
]);
