<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\ConcursoStatus;
use App\Domain\Enums\Esfera;
use App\Domain\Enums\Poder;
use Carbon\CarbonInterface;
use Database\Factories\ConcursoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $orgao_id
 * @property-read Orgao $orgao (orgao_id é obrigatório)
 * @property int|null $banca_id
 * @property string|null $uf
 * @property int|null $municipio_id
 * @property Esfera $esfera
 * @property Poder $poder
 * @property ConcursoStatus $status
 * @property string $titulo
 * @property string|null $resumo
 * @property string|null $numero_edital
 * @property int|null $ano
 * @property string|null $url_edital
 * @property string|null $url_inscricao
 * @property string|null $url_pagina
 * @property CarbonInterface|null $inscricao_inicio
 * @property CarbonInterface|null $inscricao_fim
 * @property CarbonInterface|null $data_prova
 * @property int|null $taxa_min_centavos
 * @property int|null $taxa_max_centavos
 * @property int|null $vagas_total
 * @property int|null $salario_max_centavos
 * @property bool $has_ti
 * @property bool $has_tec_enfermagem
 * @property bool $matches_filter
 * @property bool $has_a_confirmar
 * @property string $fingerprint
 * @property string $search_text
 * @property string $confianca
 * @property bool $needs_review
 * @property list<string> $review_reasons
 * @property CarbonInterface $first_seen_at
 * @property CarbonInterface|null $last_checked_at
 * @property CarbonInterface|null $status_changed_at
 * @property CarbonInterface|null $latest_news_at  notícia mais recente já incorporada (NewsOrder)
 * @property string $tipo
 * @property int|null $salario_faixa_min
 * @property int|null $salario_faixa_max
 * @property array<string, int> $field_authority
 * @property CarbonInterface|null $reviewed_at
 * @property int|null $reviewed_by
 * @property list<string> $cargos_rejeitados  nomes (normalizados) que a IA recusou como cargo
 * @property string|null $cargos_verificados_hash  assinatura da lista de cargos já verificada pela IA
 * @property CarbonInterface|null $cargos_verificados_em
 */
class Concurso extends Model
{
    /** @use HasFactory<ConcursoFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'orgao_id', 'banca_id', 'uf', 'municipio_id', 'esfera', 'poder', 'status', 'titulo', 'resumo',
        'numero_edital', 'ano', 'url_edital', 'url_inscricao', 'url_pagina', 'inscricao_inicio',
        'inscricao_fim', 'data_prova', 'taxa_min_centavos', 'taxa_max_centavos', 'vagas_total',
        'salario_max_centavos', 'has_ti', 'has_tec_enfermagem', 'matches_filter', 'has_a_confirmar', 'fingerprint',
        'search_text', 'confianca', 'needs_review', 'review_reasons', 'first_seen_at', 'last_checked_at',
        'status_changed_at', 'tipo', 'salario_faixa_min', 'salario_faixa_max', 'field_authority',
        'reviewed_at', 'reviewed_by', 'latest_news_at', 'cargos_rejeitados', 'cargos_verificados_hash',
        'cargos_verificados_em',
    ];

    /**
     * A coluna gerada `search` (tsvector) não é serializada.
     *
     * @var list<string>
     */
    protected $hidden = ['search', 'search_text'];

    /**
     * Nomes (normalizados) que a IA recusou como cargo. Concurso ainda não lido do banco (recém-montado
     * pela coleta) não tem a coluna carregada: lista vazia.
     *
     * @return list<string>
     */
    public function rejectedCargoKeys(): array
    {
        return array_key_exists('cargos_rejeitados', $this->attributes)
            ? array_values(array_map('strval', (array) $this->cargos_rejeitados))
            : [];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'esfera' => Esfera::class,
            'poder' => Poder::class,
            'status' => ConcursoStatus::class,
            'inscricao_inicio' => 'date',
            'inscricao_fim' => 'date',
            'data_prova' => 'date',
            'has_ti' => 'boolean',
            'has_tec_enfermagem' => 'boolean',
            'matches_filter' => 'boolean',
            'has_a_confirmar' => 'boolean',
            'needs_review' => 'boolean',
            'review_reasons' => 'array',
            'confianca' => 'decimal:2',
            'first_seen_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'latest_news_at' => 'datetime',
            'field_authority' => 'array',
            'reviewed_at' => 'datetime',
            'cargos_rejeitados' => 'array',
            'cargos_verificados_em' => 'datetime',
        ];
    }

    /**
     * Busca textual em português, sem acentos, sobre órgão, cargos, município e banca.
     *
     * @param  Builder<Concurso>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }

        $query->where(function (Builder $q) use ($term): void {
            $q->whereRaw("search @@ websearch_to_tsquery('pt_unaccent', ?)", [$term])
                ->orWhereRaw('f_unaccent(lower(titulo)) % f_unaccent(lower(?))', [$term]);
        });
    }

    /** @param  Builder<Concurso>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', array_map(static fn(ConcursoStatus $s) => $s->value, ConcursoStatus::active()));
    }

    /** @return BelongsTo<Orgao, $this> */
    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    /** @return BelongsTo<Banca, $this> */
    public function banca(): BelongsTo
    {
        return $this->belongsTo(Banca::class);
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id', 'ibge_id');
    }

    /** @return HasMany<Cargo, $this> */
    public function cargos(): HasMany
    {
        return $this->hasMany(Cargo::class);
    }

    /** @return HasMany<ConcursoSource, $this> */
    public function concursoSources(): HasMany
    {
        return $this->hasMany(ConcursoSource::class);
    }

    /** @return BelongsToMany<Source, $this> */
    public function sources(): BelongsToMany
    {
        return $this->belongsToMany(Source::class, 'concurso_sources')
            ->withPivot(['url', 'external_id', 'first_seen_at', 'last_seen_at']);
    }

    /** @return HasMany<ConcursoVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ConcursoVersion::class);
    }

    /** @return HasMany<ConcursoEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ConcursoEvent::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return HasMany<UserConcurso, $this> */
    public function trackings(): HasMany
    {
        return $this->hasMany(UserConcurso::class);
    }
}
