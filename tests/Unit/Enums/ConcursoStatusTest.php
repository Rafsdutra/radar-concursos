<?php

declare(strict_types=1);

use App\Domain\Enums\ConcursoStatus as S;

it('permite avançar no fluxo, inclusive pulando etapas', function (S $from, S $to) {
    expect($from->canTransitionTo($to))->toBeTrue();
})->with([
    [S::Previsto, S::Autorizado],
    [S::Previsto, S::EditalPublicado],
    [S::Autorizado, S::InscricoesAbertas],
    [S::InscricoesAbertas, S::InscricoesEncerradas],
    [S::ProvasRealizadas, S::Homologado],
]);

it('não permite retroceder no fluxo', function (S $from, S $to) {
    expect($from->canTransitionTo($to))->toBeFalse();
})->with([
    [S::EditalPublicado, S::Previsto],
    [S::InscricoesAbertas, S::BancaDefinida],
    [S::ProvasRealizadas, S::InscricoesAbertas],
]);

it('permite reabrir inscrições após encerramento (prorrogação)', function () {
    expect(S::InscricoesEncerradas->canTransitionTo(S::InscricoesAbertas))->toBeTrue();
});

it('permite suspender ou cancelar de qualquer estado não terminal', function (S $from) {
    expect($from->canTransitionTo(S::Suspenso))->toBeTrue()
        ->and($from->canTransitionTo(S::Cancelado))->toBeTrue();
})->with([S::Previsto, S::EditalPublicado, S::InscricoesAbertas, S::ProvasRealizadas]);

it('retoma qualquer estado do fluxo depois de suspenso', function () {
    expect(S::Suspenso->canTransitionTo(S::InscricoesAbertas))->toBeTrue()
        ->and(S::Suspenso->canTransitionTo(S::Previsto))->toBeTrue();
});

it('não sai de estados terminais', function (S $terminal) {
    foreach (S::cases() as $to) {
        expect($terminal->canTransitionTo($to))->toBe($to === $terminal);
    }
})->with([S::Homologado, S::Cancelado]);

it('considera ativos apenas os concursos ainda em andamento', function () {
    expect(S::active())
        ->toContain(S::Previsto, S::InscricoesAbertas, S::Suspenso)
        ->not->toContain(S::ProvasRealizadas, S::Homologado, S::Cancelado);
});
