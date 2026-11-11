<?php

declare(strict_types=1);

use App\Domain\Normalization\PtDateParser;
use Carbon\CarbonImmutable;

beforeEach(fn() => $this->ref = CarbonImmutable::parse('2026-11-11'));

it('lê datas em português', function (string $text, ?string $expected) {
    expect(PtDateParser::parse($text, $this->ref)?->toDateString())->toBe($expected);
})->with([
    ['15 de dezembro de 2026', '2026-12-15'],
    ['1º de março de 2027', '2027-03-01'],
    ['prova no dia 31 de janeiro de 2027', '2027-01-31'],
    ['15/12/2026', '2026-12-15'],
    ['Reaberto até24/11/2026', '2026-11-24'],
    ['31/02/2026', null],
    ['sem data', null],
]);

it('infere o ano quando omitido', function () {
    expect(PtDateParser::parse('15 de dezembro', $this->ref)?->toDateString())->toBe('2026-12-15')
        // janeiro, mais de 6 meses "no passado" em relação a novembro → ano seguinte
        ->and(PtDateParser::parse('10 de janeiro', $this->ref)?->toDateString())->toBe('2027-01-10');
});

it('lê intervalos', function (string $text, ?string $start, ?string $end) {
    [$a, $b] = PtDateParser::parseRange($text, $this->ref);

    expect([$a?->toDateString(), $b?->toDateString()])->toBe([$start, $end]);
})->with([
    ['de 4 a 24 de novembro de 2026', '2026-11-04', '2026-11-24'],
    ['entre 24 de outubro e 25 de novembro de 2026', '2026-10-24', '2026-11-25'],
    ['de 7 de outubro de 2026 a 5 de novembro de 2026', '2026-10-07', '2026-11-05'],
    ['de 20 de dezembro de 2026 a 10 de janeiro de 2027', '2026-12-20', '2027-01-10'],
    ['14/11 a 24/11/2026', '2026-11-14', '2026-11-24'],
    ['16 a 24/11/2026', '2026-11-16', '2026-11-24'],
    ['nada aqui', null, null],
]);

it('encontra todos os intervalos de um texto', function () {
    $ranges = PtDateParser::parseAllRanges(
        'O prazo inicial, de 9 de outubro de 2026 a 3 de novembro de 2026, foi reaberto de 4 a 24 de novembro de 2026.',
        $this->ref,
    );

    expect($ranges)->toHaveCount(2)
        ->and($ranges[1][0]?->toDateString())->toBe('2026-11-04')
        ->and($ranges[1][1]?->toDateString())->toBe('2026-11-24');
});
