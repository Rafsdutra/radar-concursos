<?php

declare(strict_types=1);

use App\Domain\Enums\ConcursoEventType as E;
use App\Domain\Enums\NotificationType as N;
use App\Domain\Notifications\EventRouting;
use App\Domain\Notifications\QuietHours;

it('respeita o horário de silêncio, inclusive cruzando a meia-noite', function (?string $start, ?string $end, string $at, bool $quiet) {
    expect((new QuietHours($start, $end))->isQuietAt(new DateTimeImmutable("2026-11-11 {$at}")))->toBe($quiet);
})->with([
    ['22:00', '07:00', '23:30', true],
    ['22:00', '07:00', '03:00', true],
    ['22:00', '07:00', '07:00', false],
    ['22:00', '07:00', '12:00', false],
    ['13:00', '14:00', '13:30', true],
    ['13:00', '14:00', '14:00', false],
    [null, null, '03:00', false],
    ['22:00:00', '07:00:00', '23:00', true],
]);

it('calcula quando o silêncio termina', function () {
    $q = new QuietHours('22:00', '07:00');

    expect($q->endsAfter(new DateTimeImmutable('2026-11-11 23:30'))->format('Y-m-d H:i'))->toBe('2026-11-12 07:00')
        ->and($q->endsAfter(new DateTimeImmutable('2026-11-12 03:00'))->format('Y-m-d H:i'))->toBe('2026-11-12 07:00');
});

it('roteia eventos para o tipo de notificação conforme perfil e favorito', function (E $event, bool $matches, bool $fav, ?N $expected) {
    expect(EventRouting::typeFor($event, $matches, $fav))->toBe($expected);
})->with([
    [E::Descoberto, true, false, N::NovoConcurso],
    [E::Descoberto, false, true, null],
    [E::EditalPublicado, true, false, N::EditalPublicado],
    [E::EditalPublicado, false, true, N::EditalPublicado],
    [E::InscricoesAbertas, false, true, N::InscricoesAbertas],
    [E::InscricoesAbertas, false, false, null],
    [E::DatasInscricaoAlteradas, true, false, null],
    [E::DatasInscricaoAlteradas, false, true, N::AlteracaoFavorito],
    [E::Retificacao, false, true, N::AlteracaoFavorito],
    [E::NovaFonte, true, true, null],
]);

it('"a confirmar" avisa descoberta, edital e inscrições, mas não mudança de dados', function (E $event, ?N $expected) {
    expect(EventRouting::typeFor($event, false, false, aConfirmar: true))->toBe($expected);
})->with([
    [E::Descoberto, N::NovoConcurso],
    [E::EditalPublicado, N::EditalPublicado],
    [E::InscricoesAbertas, N::InscricoesAbertas],
    [E::DatasInscricaoAlteradas, null],
    [E::Retificacao, null],
]);
