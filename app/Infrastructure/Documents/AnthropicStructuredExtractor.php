<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use Anthropic\Client;
use App\Application\Contracts\StructuredExtractor;
use App\Application\Documents\LlmExtraction;
use App\Application\Documents\LlmRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Extração de um edital na hora, com a API da Anthropic (SDK oficial PHP). O fluxo normal usa o lote
 * (AnthropicBatchExtractor); esta é a do comando `documents:llm`.
 */
final readonly class AnthropicStructuredExtractor implements StructuredExtractor
{
    public function __construct(
        private string $apiKey,
        private AnthropicEditalPrompt $prompt,
        private float $timeoutSeconds,
        private LoggerInterface $logger,
    ) {}

    public function extract(LlmRequest $request): ?LlmExtraction
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY não configurada.');
        }

        $message = (new Client(apiKey: $this->apiKey))->messages->create(
            ...$this->prompt->params($request),
            requestOptions: ['timeout' => $this->timeoutSeconds],
        );

        $result = $this->prompt->parse($message);
        if (is_string($result)) {
            $this->logger->warning('llm.unusable_output', ['document_id' => $request->documentId, 'reason' => $result, 'model' => $message->model]);

            return null;
        }

        return $result;
    }
}
