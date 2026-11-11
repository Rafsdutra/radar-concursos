<?php

declare(strict_types=1);

namespace App\Application\Review;

use Carbon\CarbonImmutable;

/** Correção manual de um concurso (dados gerais + cargos). */
final readonly class ReviewData
{
    /** @param  list<CargoReviewData>  $cargos */
    public function __construct(
        public ?CarbonImmutable $inscricaoInicio,
        public ?CarbonImmutable $inscricaoFim,
        public ?CarbonImmutable $dataProva,
        public ?string $numeroEdital,
        public ?int $vagasTotal,
        public array $cargos,
        public bool $markReviewed = true,
    ) {}
}
