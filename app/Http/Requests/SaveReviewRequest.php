<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\Review\CargoReviewData;
use App\Application\Review\ReviewData;
use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Correção manual de um concurso (valores monetários em reais no formulário). */
final class SaveReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'inscricao_inicio' => ['nullable', 'date_format:Y-m-d'],
            'inscricao_fim' => ['nullable', 'date_format:Y-m-d'],
            'data_prova' => ['nullable', 'date_format:Y-m-d'],
            'numero_edital' => ['nullable', 'string', 'max:50'],
            'vagas_total' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'mark_reviewed' => ['required', 'boolean'],
            'cargos' => ['required', 'array', 'min:1', 'max:300'],
            'cargos.*.id' => ['nullable', 'integer'],
            'cargos.*.nome' => ['required', 'string', 'min:2', 'max:255'],
            'cargos.*.escolaridade' => ['nullable', Rule::in(Escolaridade::values())],
            'cargos.*.formacao' => ['nullable', Rule::in(Formacao::values())],
            'cargos.*.vagas' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cargos.*.cadastro_reserva' => ['required', 'boolean'],
            'cargos.*.salario_base' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'cargos.*.remuneracao_total' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'cargos.*.jornada' => ['nullable', 'string', 'max:50'],
            'cargos.*.remove' => ['required', 'boolean'],
        ];
    }

    public function toData(): ReviewData
    {
        /** @var list<array<string, mixed>> $cargos */
        $cargos = array_values((array) $this->validated('cargos'));

        return new ReviewData(
            inscricaoInicio: self::toDate($this->validated('inscricao_inicio')),
            inscricaoFim: self::toDate($this->validated('inscricao_fim')),
            dataProva: self::toDate($this->validated('data_prova')),
            numeroEdital: self::toStr($this->validated('numero_edital')),
            vagasTotal: $this->validated('vagas_total') === null ? null : (int) $this->validated('vagas_total'),
            cargos: array_map(static fn(array $c) => new CargoReviewData(
                id: isset($c['id']) ? (int) $c['id'] : null,
                nome: trim((string) $c['nome']),
                escolaridade: Escolaridade::tryFrom((string) ($c['escolaridade'] ?? '')),
                formacao: Formacao::tryFrom((string) ($c['formacao'] ?? '')),
                vagas: isset($c['vagas']) ? (int) $c['vagas'] : null,
                cadastroReserva: filter_var($c['cadastro_reserva'] ?? false, FILTER_VALIDATE_BOOLEAN),
                salarioBase: self::cents($c['salario_base'] ?? null),
                remuneracaoTotal: self::cents($c['remuneracao_total'] ?? null),
                jornada: self::toStr($c['jornada'] ?? null),
                remove: filter_var($c['remove'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ), $cargos),
            markReviewed: $this->boolean('mark_reviewed'),
        );
    }

    private static function toDate(mixed $v): ?CarbonImmutable
    {
        return is_string($v) && $v !== '' ? CarbonImmutable::createFromFormat('Y-m-d', $v)?->startOfDay() : null;
    }

    private static function cents(mixed $reais): ?int
    {
        return is_numeric($reais) && (float) $reais > 0 ? (int) round((float) $reais * 100) : null;
    }

    private static function toStr(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
