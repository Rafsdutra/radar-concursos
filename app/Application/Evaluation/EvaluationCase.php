<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/** Um edital do conjunto de avaliação: o texto, a resposta guardada da IA e o gabarito. */
final readonly class EvaluationCase
{
    /**
     * @param  array<string, mixed>|null  $llmPayload  resposta da IA (null = ainda não lida)
     * @param  array<string, mixed>  $llmMeta  como a IA leu (entrada texto/pdf, texto truncado...)
     */
    public function __construct(
        public string $slug,
        public string $text,
        public ?array $llmPayload,
        public array $llmMeta,
        public ?ExpectedEdital $expected,
    ) {}

    public function llmTruncated(): bool
    {
        return ($this->llmMeta['truncated'] ?? false) === true;
    }
}
