<?php

declare(strict_types=1);

namespace App\Infrastructure\Documents;

use Anthropic\Client;
use Anthropic\Messages\Message;
use App\Application\Concursos\CargoNameVerdict;
use App\Application\Contracts\CargoNameJudge;
use RuntimeException;

/**
 * Verificação dos nomes de cargo com a API da Anthropic (SDK oficial PHP): uma chamada curta por
 * concurso, com saída JSON restrita pelo schema (structured outputs). Só nomes, sem o edital: barato.
 */
final readonly class AnthropicCargoNameJudge implements CargoNameJudge
{
    public const int MAX_TOKENS = 4000;

    private const string SYSTEM = <<<'TXT'
        Você revisa a lista de cargos de um concurso público brasileiro, montada automaticamente a partir
        de notícias e editais. Às vezes entram na lista itens que não são cargos: disciplinas da prova
        (ex.: "Língua Portuguesa", "Noções de Direito"), etapas (ex.: "Avaliação psicológica"), critérios
        de avaliação (ex.: "Atenção e vigilância"), requisitos, documentos, condições de isenção,
        benefícios, órgãos, títulos de seção e frases soltas.
        Entre os itens "em dúvida", diga quais NÃO são cargo. Conta como cargo: nome de cargo, função,
        emprego, especialidade ou área de atuação de um cargo (ex.: "Matemática" numa lista de vagas para
        professor, "Enfermagem do Trabalho"). Na dúvida, considere cargo e deixe fora da resposta.
        Responda só com o JSON do schema, repetindo os nomes exatamente como vieram.
        TXT;

    public function __construct(
        private string $apiKey,
        private string $model,
        private float $timeoutSeconds,
    ) {}

    public function judge(string $concurso, array $todos, array $emDuvida): ?CargoNameVerdict
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY não configurada.');
        }

        $message = (new Client(apiKey: $this->apiKey))->messages->create(
            ...$this->params($concurso, $todos, $emDuvida),
            requestOptions: ['timeout' => $this->timeoutSeconds],
        );

        return $this->parse($message, $emDuvida);
    }

    /**
     * @param  list<string>  $todos
     * @param  list<string>  $emDuvida
     * @return array{model: string, maxTokens: int, system: string, messages: list<array{role: string, content: string}>, outputConfig: array<string, mixed>}
     */
    public function params(string $concurso, array $todos, array $emDuvida): array
    {
        $lista = static fn(array $nomes): string => implode("\n", array_map(static fn(string $n) => '- ' . $n, $nomes));
        $content = "Concurso: {$concurso}\n\nLista completa de cargos:\n{$lista($todos)}\n\nItens em dúvida:\n{$lista($emDuvida)}";

        return [
            'model' => $this->model,
            'maxTokens' => self::MAX_TOKENS,
            'system' => self::SYSTEM,
            'messages' => [['role' => 'user', 'content' => $content]],
            'outputConfig' => [
                'effort' => 'low',
                'format' => ['type' => 'json_schema', 'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'nao_sao_cargos' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_values(array_unique($emDuvida))]],
                    ],
                    'required' => ['nao_sao_cargos'],
                    'additionalProperties' => false,
                ]],
            ],
        ];
    }

    /** @param  list<string>  $emDuvida */
    public function parse(Message $message, array $emDuvida): ?CargoNameVerdict
    {
        $stop = (string) $message->stopReason;
        if ($stop === 'refusal' || $stop === 'max_tokens') {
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
        if (! is_array($payload) || ! isset($payload['nao_sao_cargos']) || ! is_array($payload['nao_sao_cargos'])) {
            return null;
        }
        $validos = array_flip($emDuvida);
        $nomes = array_values(array_filter(array_map('strval', $payload['nao_sao_cargos']), static fn(string $n) => isset($validos[$n])));

        return new CargoNameVerdict(
            naoSaoCargos: $nomes,
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
        );
    }
}
