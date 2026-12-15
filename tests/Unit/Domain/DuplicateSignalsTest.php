<?php

declare(strict_types=1);

use App\Domain\Concursos\Duplicates\DuplicateProfile;
use App\Domain\Concursos\Duplicates\DuplicateSignals;

it('aponta os sinais em comum', function () {
    $a = new DuplicateProfile('1/2026', '2026-12-28', '2027-01-31', ['professor', 'motorista']);
    $b = new DuplicateProfile(null, '2026-12-28', '2027-01-31', ['professor', 'motorista', 'enfermeiro']);

    expect(DuplicateSignals::between($a, $b))->toBe([DuplicateSignals::PROVA, DuplicateSignals::FIM, DuplicateSignals::CARGOS])
        ->and(DuplicateSignals::commonCargos($a, $b))->toBe(2);
});

it('editais diferentes nunca são o mesmo concurso', function () {
    $a = new DuplicateProfile('1/2026', '2026-12-28', '2027-01-31', ['professor']);
    $b = new DuplicateProfile('2/2026', '2026-12-28', '2027-01-31', ['professor']);

    expect(DuplicateSignals::between($a, $b))->toBe([]);
});

it('o mesmo edital basta', function () {
    expect(DuplicateSignals::between(new DuplicateProfile('1/2026', null, null, []), new DuplicateProfile('1/2026', null, null, [])))
        ->toBe([DuplicateSignals::EDITAL]);
});

it('um cargo só em comum, sem datas, não é sinal', function () {
    $a = new DuplicateProfile(null, null, null, ['professor']);
    $b = new DuplicateProfile(null, null, null, ['professor', 'motorista']);

    expect(DuplicateSignals::between($a, $b))->toBe([])
        ->and(DuplicateSignals::between(new DuplicateProfile(null, null, null, []), new DuplicateProfile(null, null, null, [])))->toBe([]);
});
