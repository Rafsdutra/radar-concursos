<?php

declare(strict_types=1);

use App\Application\Collection\SourceHealthEvaluator;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

function healthAt(string $now): SourceHealthEvaluator
{
    $clock = new class ($now) implements ClockInterface {
        public function __construct(private string $now) {}

        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable($this->now);
        }
    };

    return new SourceHealthEvaluator($clock, 24);
}

function source(array $attributes): Source
{
    return (new Source())->forceFill([
        'ativa' => true,
        'consecutive_failures' => 0,
        'last_run_at' => null,
        'last_success_at' => null,
        ...$attributes,
    ]);
}

it('considera saudável a fonte ativa que nunca rodou', function () {
    expect(healthAt('2026-11-11 12:00')->isHealthy(source([])))->toBeTrue();
});

it('exige sucesso nas últimas N horas e nenhuma falha seguida', function () {
    $health = healthAt('2026-11-11 12:00');
    $ran = ['last_run_at' => CarbonImmutable::parse('2026-11-11 11:00')];

    expect($health->isHealthy(source([...$ran, 'last_success_at' => CarbonImmutable::parse('2026-11-11 01:00')])))->toBeTrue()
        ->and($health->isHealthy(source([...$ran, 'last_success_at' => CarbonImmutable::parse('2026-11-10 11:00')])))->toBeFalse()
        ->and($health->isHealthy(source([...$ran, 'last_success_at' => null])))->toBeFalse()
        ->and($health->isHealthy(source([...$ran, 'last_success_at' => CarbonImmutable::parse('2026-11-11 11:00'), 'consecutive_failures' => 1])))->toBeFalse()
        ->and($health->isHealthy(source(['ativa' => false])))->toBeFalse();
});
