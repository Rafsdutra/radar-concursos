<?php

declare(strict_types=1);

use App\Domain\Concursos\Changes\ChangeDetector;
use App\Domain\Concursos\Changes\ChangeRule;
use App\Domain\Concursos\Changes\DetectedChange;
use App\Domain\Enums\ConcursoEventType as T;

/** Snapshot mínimo no formato documentado em ChangeDetector. */
function snap(array $overrides = []): array
{
    return [
        'status' => 'edital_publicado', 'inscricao_inicio' => '2026-11-20', 'inscricao_fim' => '2026-12-10',
        'data_prova' => null, 'taxa_min' => null, 'taxa_max' => null, 'numero_edital' => null, 'url_edital' => null,
        'banca_id' => null, 'vagas_total' => 10, 'salario_faixa_min' => null, 'salario_faixa_max' => null,
        'cargos' => [['nome' => 'analista', 'vagas' => 2, 'cr' => false, 'escolaridade' => 'superior',
            'salario_base' => 500000, 'remuneracao_total' => 500000, 'salario_min' => null, 'salario_max' => null]],
        'documentos' => [],
        ...$overrides,
    ];
}

/** @return list<T> */
function types(array $changes): array
{
    return array_map(static fn(DetectedChange $c) => $c->type, $changes);
}

it('não acusa nada quando nada mudou', function () {
    expect((new ChangeDetector())->diff(snap(), snap()))->toBe([]);
});

it('detecta o marco "previsto publicou edital"', function () {
    $changes = (new ChangeDetector())->diff(snap(['status' => 'previsto']), snap(['status' => 'edital_publicado']));

    expect(types($changes))->toBe([T::StatusAlterado, T::EditalPublicado]);
});

it('detecta abertura de inscrições com a data final no payload', function () {
    $changes = (new ChangeDetector())->diff(snap(), snap(['status' => 'inscricoes_abertas']));

    expect(types($changes))->toBe([T::StatusAlterado, T::InscricoesAbertas])
        ->and($changes[1]->payload)->toBe(['ate' => '2026-12-10']);
});

it('trata prorrogação como mudança, mas preencher um campo vazio não', function () {
    $d = new ChangeDetector();

    expect(types($d->diff(snap(), snap(['inscricao_fim' => '2026-12-20']))))->toBe([T::DatasInscricaoAlteradas])
        ->and($d->diff(snap(['data_prova' => null]), snap(['data_prova' => '2027-02-01'])))->toBe([])
        ->and(types($d->diff(snap(['data_prova' => '2027-02-01']), snap(['data_prova' => '2027-02-08']))))->toBe([T::DataProvaAlterada]);
});

it('detecta mudança de salário de um cargo já conhecido', function () {
    $novo = snap();
    $novo['cargos'][0]['remuneracao_total'] = 550000;

    $changes = (new ChangeDetector())->diff(snap(), $novo);

    expect(types($changes))->toBe([T::SalarioAlterado])
        ->and($changes[0]->payload['cargos'][0]['cargo'])->toBe('analista');
});

it('aceita regras novas sem mudar as existentes (aberto para extensão)', function () {
    $taxaRule = new class implements ChangeRule {
        public function detect(array $prev, array $curr): array
        {
            return ($prev['taxa_max'] ?? null) !== ($curr['taxa_max'] ?? null)
                ? [new DetectedChange(T::Retificacao, ['campo' => 'taxa'])]
                : [];
        }
    };
    $detector = new ChangeDetector([...ChangeDetector::defaultRules(), $taxaRule]);

    expect(types($detector->diff(snap(['taxa_max' => 10000]), snap(['taxa_max' => 12000]))))->toBe([T::Retificacao]);
});

it('gera o mesmo hash para o mesmo snapshot', function () {
    $d = new ChangeDetector();

    expect($d->hash(snap()))->toBe($d->hash(snap()))
        ->and($d->hash(snap()))->not->toBe($d->hash(snap(['vagas_total' => 11])));
});
