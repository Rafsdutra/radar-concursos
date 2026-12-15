<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\Escolaridade;
use App\Domain\Enums\Formacao;
use App\Domain\Normalization\TextNormalizer;
use Database\Factories\CargoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valores monetários em centavos.
 *
 * @property int $id
 * @property int $concurso_id
 * @property string $nome
 * @property string $nome_normalizado
 * @property string|null $area
 * @property bool $is_ti
 * @property bool $is_tec_enfermagem
 * @property Escolaridade|null $escolaridade
 * @property int|null $vagas
 * @property bool $cadastro_reserva
 * @property int|null $salario_base
 * @property int|null $remuneracao_total
 * @property int|null $salario_min
 * @property int|null $salario_max
 * @property bool $salario_desconhecido
 * @property string|null $salario_texto
 * @property string|null $jornada
 * @property string|null $lotacao
 * @property bool $matches_filter
 * @property string $confianca
 * @property string $filter_status
 * @property bool $salario_estimado
 * @property Formacao|null $formacao
 * @property Formacao|null $formacao_declarada
 * @property array<string, int> $field_authority
 */
class Cargo extends Model
{
    /** @use HasFactory<CargoFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'concurso_id', 'nome', 'nome_normalizado', 'area', 'is_ti', 'is_tec_enfermagem', 'escolaridade', 'vagas',
        'cadastro_reserva', 'salario_base', 'remuneracao_total', 'salario_min', 'salario_max',
        'salario_desconhecido', 'salario_texto', 'jornada', 'lotacao', 'matches_filter', 'confianca', 'filter_status', 'salario_estimado',
        'formacao', 'formacao_declarada', 'field_authority',
    ];

    /** Colunas que temVagaOuSalario() lê (para selects parciais). */
    public const array DADOS_DE_CARGO = ['vagas', 'cadastro_reserva', 'salario_base', 'remuneracao_total', 'salario_min', 'salario_max', 'salario_estimado'];

    /**
     * Tem vaga, cadastro reserva ou salário próprio: um dado que só um cargo de verdade tem. Salário
     * estimado (o do concurso copiado para o cargo) não conta.
     */
    public function temVagaOuSalario(): bool
    {
        $salario = ! $this->salario_estimado
            && ($this->salario_base !== null || $this->remuneracao_total !== null || $this->salario_min !== null || $this->salario_max !== null);

        return $this->vagas !== null || $this->cadastro_reserva || $salario;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_ti' => 'boolean',
            'is_tec_enfermagem' => 'boolean',
            'escolaridade' => Escolaridade::class,
            'cadastro_reserva' => 'boolean',
            'salario_desconhecido' => 'boolean',
            'matches_filter' => 'boolean',
            'salario_estimado' => 'boolean',
            'formacao' => Formacao::class,
            'formacao_declarada' => Formacao::class,
            'confianca' => 'decimal:2',
            'field_authority' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Cargo $cargo): void {
            $cargo->nome_normalizado = TextNormalizer::normalize($cargo->nome);
        });
    }

    /** @return BelongsTo<Concurso, $this> */
    public function concurso(): BelongsTo
    {
        return $this->belongsTo(Concurso::class);
    }
}
