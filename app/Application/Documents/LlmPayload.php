<?php

declare(strict_types=1);

namespace App\Application\Documents;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;
use App\Domain\Normalization\SalaryInfo;
use App\Models\Concurso;
use Carbon\CarbonImmutable;

/**
 * Leitura do JSON devolvido pelo LLM (formato de EditalSchema): reais → centavos, datas AAAA-MM-DD,
 * enums. Valores fora do formato viram null (nunca chegam ao banco).
 */
final class LlmPayload
{
    /** Confiança atribuída aos dados vindos do LLM. */
    public const float CONFIANCA = 0.8;

    /** @param  array<string, mixed>  $payload */
    public static function toRaw(Concurso $concurso, array $payload, string $url): RawConcurso
    {
        return new RawConcurso(
            url: $url,
            titulo: $concurso->titulo,
            orgaoNome: $concurso->orgao->nome,
            uf: $concurso->uf,
            municipioNome: $concurso->municipio?->nome,
            esfera: $concurso->esfera,
            numeroEdital: self::string($payload['numero_edital'] ?? null),
            inscricaoInicio: self::date($payload['inscricao_inicio'] ?? null),
            inscricaoFim: self::date($payload['inscricao_fim'] ?? null),
            dataProva: self::date($payload['data_prova'] ?? null),
            taxaMin: self::cents($payload['taxa_min_reais'] ?? null),
            taxaMax: self::cents($payload['taxa_max_reais'] ?? null),
            cargos: self::cargos($payload),
            confianca: self::CONFIANCA,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<RawCargo>
     */
    public static function cargos(array $payload): array
    {
        $cargos = [];
        foreach ((array) ($payload['cargos'] ?? []) as $c) {
            if (! is_array($c) || trim((string) ($c['nome'] ?? '')) === '') {
                continue;
            }
            $base = self::cents($c['salario_base_reais'] ?? null);
            $total = self::cents($c['remuneracao_total_reais'] ?? null);
            $cargos[] = new RawCargo(
                nome: mb_substr(trim((string) $c['nome']), 0, 255),
                vagas: isset($c['vagas']) && is_numeric($c['vagas']) && (int) $c['vagas'] >= 0 ? (int) $c['vagas'] : null,
                cadastroReserva: (bool) ($c['cadastro_reserva'] ?? false),
                escolaridade: Escolaridade::tryFrom((string) ($c['escolaridade'] ?? '')),
                salario: $base === null && $total === null ? null : new SalaryInfo(base: $base, total: $total, text: 'LLM'),
                jornada: self::string($c['jornada'] ?? null, 40),
                formacao: Formacao::tryFrom((string) ($c['formacao'] ?? '')),
            );
        }

        return $cargos;
    }

    public static function cents(mixed $reais): ?int
    {
        return is_numeric($reais) && (float) $reais > 0 ? (int) round((float) $reais * 100) : null;
    }

    public static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $value)?->startOfDay() ?: null;
    }

    private static function string(mixed $value, int $max = 60): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $max);
    }
}
