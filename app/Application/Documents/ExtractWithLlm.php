<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Contracts\StructuredExtractor;
use App\Models\Concurso;
use App\Models\Document;
use App\Models\ExtractionSuggestion;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Extração via LLM (opcional): só para editais em que a leitura por regras deixou lacunas.
 * O resultado NÃO é aplicado direto: vira uma sugestão na fila de revisão.
 * Limite diário de chamadas; texto acima do limite é cortado e isso fica registrado na sugestão.
 */
final readonly class ExtractWithLlm
{
    public function __construct(
        private StructuredExtractor $extractor,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private bool $enabled = false,
        private int $dailyLimit = 50,
        private int $maxInputChars = 200000,
    ) {}

    /** @return string created | disabled | limit | skipped | failed */
    public function __invoke(Document $doc): string
    {
        if (! $this->enabled) {
            return 'disabled';
        }
        if ($doc->concurso_id === null || $doc->texto === null || trim($doc->texto) === '') {
            return 'skipped';
        }
        if (ExtractionSuggestion::query()->where('document_id', $doc->id)->whereIn('status', ['pending', 'applied'])->exists()) {
            return 'skipped';
        }
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        if (ExtractionSuggestion::query()->where('provider', '!=', 'manual')->where('created_at', '>=', $today)->count() >= $this->dailyLimit) {
            $this->logger->warning('llm.daily_limit', ['document_id' => $doc->id, 'limit' => $this->dailyLimit]);

            return 'limit';
        }

        $concurso = Concurso::query()->with('orgao')->findOrFail($doc->concurso_id);
        $length = mb_strlen($doc->texto);
        $truncated = $length > $this->maxInputChars;
        $text = $truncated ? mb_substr($doc->texto, 0, $this->maxInputChars) : $doc->texto;

        try {
            $result = $this->extractor->extract($text, [
                'orgao' => $concurso->orgao->nome,
                'titulo' => $concurso->titulo,
                'uf' => $concurso->uf,
            ]);
        } catch (Throwable $e) {
            $this->logger->warning('llm.failed', ['document_id' => $doc->id, 'error' => $e->getMessage()]);

            return 'failed';
        }
        if ($result === null) {
            return 'failed';
        }

        ExtractionSuggestion::query()->create([
            'concurso_id' => $concurso->id,
            'document_id' => $doc->id,
            'provider' => $result->provider,
            'model' => $result->model,
            'payload' => [...$result->payload, '_meta' => ['truncated' => $truncated, 'text_chars' => $length, 'sent_chars' => mb_strlen($text)]],
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'status' => 'pending',
        ]);
        $this->logger->info('llm.suggestion', [
            'document_id' => $doc->id, 'concurso_id' => $concurso->id,
            'cargos' => count((array) ($result->payload['cargos'] ?? [])),
            'input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens, 'truncated' => $truncated,
        ]);

        return 'created';
    }
}
