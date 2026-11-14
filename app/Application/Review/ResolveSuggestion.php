<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\ProcessCollectedConcurso;
use App\Application\Documents\LlmPayload;
use App\Application\Documents\ProcessDocument;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Enums\DataAuthority;
use App\Models\Concurso;
use App\Models\ExtractionSuggestion;

/**
 * Aplica (ou rejeita) uma sugestão de extração. Aplicar incorpora os dados com autoridade de
 * "edital" (não sobrescreve o que já foi revisado manualmente); a revisão segue na fila
 * até alguém marcar como revisado.
 */
final readonly class ResolveSuggestion
{
    public function __construct(private ProcessCollectedConcurso $processor) {}

    public function apply(ExtractionSuggestion $suggestion): void
    {
        if ($suggestion->status !== 'pending') {
            throw new BusinessRuleViolation('Esta sugestão já foi resolvida.');
        }
        $suggestion->loadMissing('document');
        $concurso = Concurso::query()->with(['orgao', 'municipio'])->findOrFail($suggestion->concurso_id);
        $raw = self::toRaw($concurso, $suggestion);

        $this->processor->process($raw, ProcessDocument::source(), authority: DataAuthority::Edital, target: $concurso);
        $suggestion->update(['status' => 'applied']);
    }

    public function reject(ExtractionSuggestion $suggestion): void
    {
        $suggestion->update(['status' => 'rejected']);
    }

    public static function toRaw(Concurso $concurso, ExtractionSuggestion $s): RawConcurso
    {
        return LlmPayload::toRaw($concurso, $s->payload, $s->document_id !== null ? $s->document->url : ('llm:' . $s->id));
    }
}
