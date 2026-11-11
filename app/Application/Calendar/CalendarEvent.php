<?php

declare(strict_types=1);

namespace App\Application\Calendar;

use App\Models\Concurso;
use Carbon\CarbonImmutable;

final readonly class CalendarEvent
{
    public const string INSCRICAO_INICIO = 'inscricao_inicio';

    public const string INSCRICAO_FIM = 'inscricao_fim';

    public const string PROVA = 'prova';

    public function __construct(
        public CarbonImmutable $date,
        public string $kind,
        public Concurso $concurso,
    ) {}

    public function label(): string
    {
        return match ($this->kind) {
            self::INSCRICAO_INICIO => 'Abertura das inscrições',
            self::INSCRICAO_FIM => 'Fim das inscrições',
            default => 'Prova',
        };
    }
}
