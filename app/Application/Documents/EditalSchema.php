<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;

/** JSON Schema da extração estruturada de um edital (saída do LLM). Valores em reais; datas AAAA-MM-DD. */
final class EditalSchema
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $nullable = static fn(array $type) => ['anyOf' => [$type, ['type' => 'null']]];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['cargos', 'inscricao_inicio', 'inscricao_fim', 'data_prova', 'taxa_min_reais', 'taxa_max_reais', 'numero_edital', 'observacoes'],
            'properties' => [
                'cargos' => [
                    'type' => 'array',
                    'description' => 'Todos os cargos do quadro de vagas do edital.',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['nome', 'vagas', 'cadastro_reserva', 'escolaridade', 'formacao', 'salario_base_reais', 'remuneracao_total_reais', 'jornada'],
                        'properties' => [
                            'nome' => ['type' => 'string', 'description' => 'Nome do cargo como está no edital.'],
                            'vagas' => $nullable(['type' => 'integer', 'description' => 'Vagas imediatas (sem contar cadastro reserva).']),
                            'cadastro_reserva' => ['type' => 'boolean'],
                            'escolaridade' => $nullable(['type' => 'string', 'enum' => Escolaridade::values()]),
                            'formacao' => $nullable([
                                'type' => 'string',
                                'enum' => Formacao::values(),
                                'description' => 'qualquer_area = aceita qualquer graduação/curso ou nível médio sem curso específico; '
                                    . 'ti = Tecnologia da Informação; tecnico_enfermagem = Técnico em Enfermagem; '
                                    . 'especifica = exige formação/registro profissional específico (ex.: Médico, Professor, Engenheiro).',
                            ]),
                            'salario_base_reais' => $nullable(['type' => 'number', 'description' => 'Vencimento básico inicial mensal, em reais.']),
                            'remuneracao_total_reais' => $nullable(['type' => 'number', 'description' => 'Vencimento + gratificações fixas descritas no edital, em reais.']),
                            'jornada' => $nullable(['type' => 'string', 'description' => 'Carga horária semanal, ex.: "40h".']),
                        ],
                    ],
                ],
                'inscricao_inicio' => $nullable(['type' => 'string', 'format' => 'date']),
                'inscricao_fim' => $nullable(['type' => 'string', 'format' => 'date']),
                'data_prova' => $nullable(['type' => 'string', 'format' => 'date', 'description' => 'Data (provável) da prova objetiva.']),
                'taxa_min_reais' => $nullable(['type' => 'number']),
                'taxa_max_reais' => $nullable(['type' => 'number']),
                'numero_edital' => $nullable(['type' => 'string', 'description' => 'Número do edital/concurso, ex.: "01/2026".']),
                'observacoes' => $nullable(['type' => 'string', 'description' => 'Ambiguidades relevantes para a revisão humana (curto).']),
            ],
        ];
    }
}
