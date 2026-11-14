<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use Anthropic\Client;
use Anthropic\Messages\Batches\MessageBatchErroredResult;
use Anthropic\Messages\Batches\MessageBatchSucceededResult;
use App\Application\Contracts\BatchStructuredExtractor;
use App\Application\Documents\LlmBatchItem;
use App\Application\Documents\LlmRequest;
use RuntimeException;

/**
 * Extração em lote (Message Batches API: metade do preço, resultado assíncrono).
 * O custom_id de cada pedido é "doc-{id do documento}"; os resultados chegam em qualquer ordem.
 */
final readonly class AnthropicBatchExtractor implements BatchStructuredExtractor
{
    private const string PREFIX = 'doc-';

    public function __construct(
        private string $apiKey,
        private AnthropicEditalPrompt $prompt,
        private float $timeoutSeconds,
    ) {}

    public function submit(array $requests): string
    {
        $batch = $this->client()->messages->batches->create(
            requests: array_map(
                fn(LlmRequest $r) => ['customID' => self::PREFIX . $r->documentId, 'params' => $this->prompt->params($r)],
                $requests,
            ),
            requestOptions: ['timeout' => max($this->timeoutSeconds, 300.0)],
        );

        return $batch->id;
    }

    public function collect(string $batchId): ?array
    {
        $client = $this->client();
        if ($client->messages->batches->retrieve($batchId)->processingStatus !== 'ended') {
            return null;
        }

        $items = [];
        foreach ($client->messages->batches->resultsStream($batchId, requestOptions: ['timeout' => max($this->timeoutSeconds, 300.0)]) as $response) {
            if (! str_starts_with($response->customID, self::PREFIX)) {
                continue;
            }
            $documentId = (int) substr($response->customID, strlen(self::PREFIX));
            $result = $response->result;

            if ($result instanceof MessageBatchSucceededResult) {
                $parsed = $this->prompt->parse($result->message);
                $items[] = is_string($parsed)
                    ? new LlmBatchItem($documentId, null, $parsed)
                    : new LlmBatchItem($documentId, $parsed);
            } elseif ($result instanceof MessageBatchErroredResult) {
                $items[] = new LlmBatchItem($documentId, null, 'errored: ' . $result->error->error->type . ' ' . $result->error->error->message);
            } else {
                $items[] = new LlmBatchItem($documentId, null, $result->type); // canceled | expired
            }
        }

        return $items;
    }

    private function client(): Client
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY não configurada.');
        }

        return new Client(apiKey: $this->apiKey);
    }
}
