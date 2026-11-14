<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use Anthropic\Messages\Message;
use App\Application\Documents\EditalSchema;
use App\Application\Documents\LlmExtraction;
use App\Application\Documents\LlmRequest;
use App\Infrastructure\Sources\Http\RawStore;
use RuntimeException;

/**
 * Pedido e leitura da resposta da extração de edital, compartilhados pela chamada na hora e pelo lote:
 * saída JSON restrita pelo schema (structured outputs); entrada em texto ou o PDF original (base64).
 */
final readonly class AnthropicEditalPrompt
{
    public const int MAX_TOKENS = 16000;

    private const string SYSTEM = <<<'TXT'
        Você extrai dados estruturados de editais de concursos públicos brasileiros.
        Responda apenas com o JSON do schema. Use somente o que está escrito no edital: se um dado
        não aparece, use null (não estime). Valores em reais (número, ex.: 4512.33), datas em AAAA-MM-DD.
        "salario_base_reais" é o vencimento básico; "remuneracao_total_reais" só quando o edital somar
        gratificações fixas ao vencimento. Liste todos os cargos do quadro de vagas, cada um uma vez,
        com o nome exatamente como está no edital.
        Em "observacoes", aponte em uma ou duas frases o que ficou ambíguo (ex.: cronograma não encontrado).
        TXT;

    public function __construct(private RawStore $store, private string $model) {}

    /**
     * Parâmetros do Messages API (mesmo formato no lote e na chamada direta).
     *
     * @return array{model: string, maxTokens: int, system: string, messages: list<array{role: string, content: mixed}>, outputConfig: array<string, mixed>}
     */
    public function params(LlmRequest $request): array
    {
        $ctx = $request->context;
        $header = "Órgão: {$ctx['orgao']}\nConcurso: {$ctx['titulo']}\nUF: " . ($ctx['uf'] ?? 'nacional');

        if ($request->isPdf()) {
            $bytes = $request->pdfPath === null ? null : $this->store->get($request->pdfPath);
            if ($bytes === null || $bytes === '') {
                throw new RuntimeException("PDF não encontrado: {$request->pdfPath}");
            }
            $content = [
                ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($bytes)]],
                ['type' => 'text', 'text' => "{$header}\n\nO edital é o PDF acima. Extraia os dados conforme o schema."],
            ];
        } else {
            $content = "{$header}\n\nTexto do edital (extraído do PDF):\n<edital>\n{$request->text}\n</edital>";
        }

        return [
            'model' => $this->model,
            'maxTokens' => self::MAX_TOKENS,
            'system' => self::SYSTEM,
            'messages' => [['role' => 'user', 'content' => $content]],
            'outputConfig' => [
                'effort' => 'medium',
                'format' => ['type' => 'json_schema', 'schema' => EditalSchema::schema()],
            ],
        ];
    }

    /** @return LlmExtraction|string a extração, ou o motivo de não servir */
    public function parse(Message $message): LlmExtraction|string
    {
        $stop = (string) $message->stopReason;
        if ($stop === 'refusal' || $stop === 'max_tokens') {
            return "stop_reason: {$stop}";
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
            return 'saída fora do schema';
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
