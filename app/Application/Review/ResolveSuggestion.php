<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Application\Collection\DTO\RawCargo;
use App\Application\Collection\DTO\RawConcurso;
use App\Application\Collection\ProcessCollectedConcurso;
use App\Application\Documents\ProcessDocument;
use App\Application\Exceptions\BusinessRuleViolation;
use App\Domain\Enums\DataAuthority;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;
use App\Domain\Normalization\SalaryInfo;
use App\Models\Concurso;
use App\Models\ExtractionSuggestion;
use Carbon\CarbonImmutable;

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
        $p = $s->payload;
        $cargos = [];
        foreach ((array) ($p['cargos'] ?? []) as $c) {
            if (! is_array($c) || trim((string) ($c['nome'] ?? '')) === '') {
                continue;
            }
            $base = self::cents($c['salario_base_reais'] ?? null);
            $total = self::cents($c['remuneracao_total_reais'] ?? null);
            $cargos[] = new RawCargo(
                nome: trim((string) $c['nome']),
                vagas: isset($c['vagas']) && is_numeric($c['vagas']) ? (int) $c['vagas'] : null,
                cadastroReserva: (bool) ($c['cadastro_reserva'] ?? false),
                escolaridade: Escolaridade::tryFrom((string) ($c['escolaridade'] ?? '')),
                salario: $base === null && $total === null ? null : new SalaryInfo(base: $base, total: $total, text: 'LLM'),
                jornada: isset($c['jornada']) ? mb_substr((string) $c['jornada'], 0, 50) : null,
                formacao: Formacao::tryFrom((string) ($c['formacao'] ?? '')),
            );
        }

        return new RawConcurso(
            url: $s->document_id !== null ? $s->document->url : ('llm:' . $s->id),
            titulo: $concurso->titulo,
            orgaoNome: $concurso->orgao->nome,
            uf: $concurso->uf,
            municipioNome: $concurso->municipio?->nome,
            esfera: $concurso->esfera,
            numeroEdital: isset($p['numero_edital']) ? (string) $p['numero_edital'] : null,
            inscricaoInicio: self::date($p['inscricao_inicio'] ?? null),
            inscricaoFim: self::date($p['inscricao_fim'] ?? null),
            dataProva: self::date($p['data_prova'] ?? null),
            taxaMin: self::cents($p['taxa_min_reais'] ?? null),
            taxaMax: self::cents($p['taxa_max_reais'] ?? null),
            cargos: $cargos,
            confianca: 0.8,
        );
    }

    private static function cents(mixed $reais): ?int
    {
        return is_numeric($reais) && (float) $reais > 0 ? (int) round((float) $reais * 100) : null;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $value)?->startOfDay() ?: null;
    }
}
