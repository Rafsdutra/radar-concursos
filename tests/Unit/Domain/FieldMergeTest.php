<?php

declare(strict_types=1);

use App\Domain\Concursos\Authority\AuthorityStamps;
use App\Domain\Concursos\Authority\FieldMerge;
use App\Domain\Enums\DataAuthority as A;

mutates(AuthorityStamps::class, FieldMerge::class, A::class);

describe('AuthorityStamps', function () {
    it('vale "fonte" para campo sem registro e ignora lixo gravado', function () {
        $stamps = AuthorityStamps::fromArray(['vagas' => 2, 'jornada' => '3', 'x' => 9, 'y' => 'abc', 0 => 2, 'z' => 1]);

        expect($stamps->of('vagas'))->toBe(A::Edital)
            ->and($stamps->of('jornada'))->toBe(A::Manual)
            ->and($stamps->of('salario'))->toBe(A::Fonte)
            ->and($stamps->toArray())->toBe(['vagas' => 2, 'jornada' => 3]);
    });

    it('a autoridade do registro é a maior entre os campos', function () {
        expect(AuthorityStamps::none()->highest())->toBe(A::Fonte)
            ->and(AuthorityStamps::fromArray(['vagas' => 2])->highest())->toBe(A::Edital)
            ->and(AuthorityStamps::fromArray(['vagas' => 3, 'jornada' => 2])->highest())->toBe(A::Manual)
            ->and(AuthorityStamps::fromArray(['vagas' => 2, 'jornada' => 3])->highest())->toBe(A::Manual);
    });

    it('carimba só autoridade maior que fonte e nunca rebaixa', function () {
        $stamps = AuthorityStamps::none()
            ->stamp('vagas', A::Fonte)
            ->stamp('jornada', A::Manual)
            ->stamp('jornada', A::Edital)
            ->stamp('salario', A::Edital)
            ->stamp('salario', A::Manual);

        expect($stamps->toArray())->toBe(['jornada' => 3, 'salario' => 3]);
    });

    it('é imutável', function () {
        $original = AuthorityStamps::none();
        $original->stamp('vagas', A::Manual);

        expect($original->toArray())->toBe([]);
    });
});

describe('FieldMerge::incorporate (coleta)', function () {
    it('a fonte corrige a fonte, mas não o edital nem a revisão manual', function () {
        $stamps = AuthorityStamps::fromArray(['inscricao_fim' => 2, 'numero_edital' => 3]);

        $result = FieldMerge::incorporate($stamps, [
            'inscricao_fim' => '2026-12-01', 'numero_edital' => '9/2026', 'data_prova' => '2027-01-10', 'resumo' => null,
        ], A::Fonte);

        expect($result->changes)->toBe(['data_prova' => '2027-01-10'])
            ->and($result->stamps->toArray())->toBe(['inscricao_fim' => 2, 'numero_edital' => 3]);
    });

    it('o edital sobrescreve fonte e outro edital, e carimba', function () {
        $stamps = AuthorityStamps::fromArray(['inscricao_fim' => 2, 'numero_edital' => 3]);

        $result = FieldMerge::incorporate($stamps, ['inscricao_fim' => '2026-12-01', 'numero_edital' => '9/2026', 'data_prova' => '2027-01-10'], A::Edital);

        expect($result->changes)->toBe(['inscricao_fim' => '2026-12-01', 'data_prova' => '2027-01-10'])
            ->and($result->stamps->toArray())->toBe(['inscricao_fim' => 2, 'numero_edital' => 3, 'data_prova' => 2]);
    });

    it('valor nulo nunca apaga o que já se sabe', function () {
        expect(FieldMerge::incorporate(AuthorityStamps::none(), ['vagas_total' => null], A::Manual)->changes)->toBe([]);
    });
});

describe('FieldMerge::combine (fusão de duplicados)', function () {
    $ours = ['numero_edital' => null, 'inscricao_fim' => '2026-11-20', 'data_prova' => '2026-12-14', 'url_edital' => 'a.pdf'];

    it('preenche campo vazio, troca pelo de autoridade maior e mantém o próprio no empate', function () use ($ours) {
        $theirs = ['numero_edital' => '01/2026', 'inscricao_fim' => '2026-11-23', 'data_prova' => '2026-12-21', 'url_edital' => null];

        $result = FieldMerge::combine(
            $ours,
            AuthorityStamps::fromArray(['data_prova' => 2]),
            $theirs,
            AuthorityStamps::fromArray(['inscricao_fim' => 2, 'data_prova' => 2]),
        );

        expect($result->changes)->toBe(['numero_edital' => '01/2026', 'inscricao_fim' => '2026-11-23'])
            ->and($result->stamps->toArray())->toBe(['data_prova' => 2, 'inscricao_fim' => 2]);
    });

    it('revisão manual do que fica não é trocada nem pelo edital do duplicado', function () use ($ours) {
        $result = FieldMerge::combine(
            $ours,
            AuthorityStamps::fromArray(['inscricao_fim' => 3]),
            ['inscricao_fim' => '2026-11-23'],
            AuthorityStamps::fromArray(['inscricao_fim' => 2]),
        );

        expect($result->changes)->toBe([])
            ->and($result->stamps->toArray())->toBe(['inscricao_fim' => 3]);
    });

    it('campo vazio preenchido por fonte não ganha carimbo', function () {
        $result = FieldMerge::combine(['vagas_total' => null], AuthorityStamps::none(), ['vagas_total' => 10], AuthorityStamps::none());

        expect($result->changes)->toBe(['vagas_total' => 10])
            ->and($result->stamps->toArray())->toBe([]);
    });
});
