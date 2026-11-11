<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use Anthropic\Client;
use App\Application\Contracts\StructuredExtractor;
use App\Application\Documents\EditalSchema;
use App\Application\Documents\LlmExtraction;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Extração estruturada de editais com a API da Anthropic (SDK oficial PHP), com saída JSON
 * restrita pelo schema (structured outputs). O resultado vira sugestão para revisão humana.
 */
final readonly class AnthropicStructuredExtractor implements StructuredExtractor
{
    private const string SYSTEM = <<<'TXT'
        Você extrai dados estruturados de editais de concursos públicos brasileiros.
        Responda apenas com o JSON do schema. Use somente o que está escrito no texto: se um dado
        não aparece, use null (não estime). Valores em reais (número, ex.: 4512.33), datas em AAAA-MM-DD.
        "salario_base_reais" é o vencimento básico; "remuneracao_total_reais" só quando o edital somar
        gratificações fixas ao vencimento. Liste todos os cargos do quadro de vagas, cada um uma vez.
        Em "observacoes", aponte em uma ou duas frases o que ficou ambíguo (ex.: cronograma não encontrado).
        TXT;

    public function __construct(
        private string $apiKey,
        private string $model,
        private float $timeoutSeconds,
        private LoggerInterface $logger,
    ) {}

    public function extract(string $text, array $context): ?LlmExtraction
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY não configurada.');
        }

        $client = new Client(apiKey: $this->apiKey);
        $header = "Órgão: {$context['orgao']}\nConcurso: {$context['titulo']}\nUF: " . ($context['uf'] ?? 'nacional');

        $message = $client->messages->create(
            model: $this->model,
            maxTokens: 16000,
            system: self::SYSTEM,
            messages: [[
                'role' => 'user',
                'content' => "{$header}\n\nTexto do edital (extraído do PDF):\n<edital>\n{$text}\n</edital>",
            ]],
            outputConfig: [
                'effort' => 'medium',
                'format' => ['type' => 'json_schema', 'schema' => EditalSchema::schema()],
            ],
            requestOptions: ['timeout' => $this->timeoutSeconds],
        );

        $stop = (string) $message->stopReason;
        if ($stop === 'refusal' || $stop === 'max_tokens') {
            $this->logger->warning('llm.incomplete', ['stop_reason' => $stop, 'model' => $message->model]);

            return null;
        }

        $json = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = $block->text;
                break;
            }
        }
        $payload = $json === null ? null : json_decode($json, true);
        if (! is_array($payload) || ! isset($payload['cargos']) || ! is_array($payload['cargos'])) {
            $this->logger->warning('llm.invalid_output', ['model' => $message->model]);

            return null;
        }

        return new LlmExtraction(
            payload: $payload,
            provider: 'anthropic',
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
        );
    }
}
