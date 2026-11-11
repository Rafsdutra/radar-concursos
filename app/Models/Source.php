<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\SourceType;
use Carbon\CarbonInterface;
use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $nome
 * @property SourceType $tipo
 * @property string $adapter_class
 * @property string|null $base_url
 * @property int|null $banca_id
 * @property array<string, mixed> $config
 * @property bool $ativa
 * @property int $frequencia_minutos
 * @property int $prioridade
 * @property string|null $disabled_reason
 * @property CarbonInterface|null $robots_checked_at
 * @property CarbonInterface|null $last_run_at
 * @property CarbonInterface|null $last_success_at
 * @property CarbonInterface|null $last_failure_at
 * @property string|null $last_error
 * @property int $consecutive_failures
 * @property int|null $avg_items
 * @property CarbonInterface|null $health_alerted_at
 */
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'slug', 'nome', 'tipo', 'adapter_class', 'base_url', 'banca_id', 'config', 'ativa',
        'frequencia_minutos', 'prioridade', 'disabled_reason',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => SourceType::class,
            'config' => 'array',
            'ativa' => 'boolean',
            'robots_checked_at' => 'datetime',
            'last_run_at' => 'datetime',
            'last_success_at' => 'datetime',
            'last_failure_at' => 'datetime',
            'health_alerted_at' => 'datetime',
        ];
    }

    /** @param  Builder<Source>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('ativa', true);
    }

    /** Fonte vencida para rodar de novo, segundo sua frequência. */
    public function isDue(?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        return $this->ativa
            && $this->frequencia_minutos > 0
            && ($this->last_run_at === null || $this->last_run_at->addMinutes($this->frequencia_minutos)->lte($now));
    }

    /** @return BelongsTo<Banca, $this> */
    public function banca(): BelongsTo
    {
        return $this->belongsTo(Banca::class);
    }

    /** @return HasMany<SourceRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(SourceRun::class);
    }

    /** @return HasMany<ConcursoSource, $this> */
    public function concursoSources(): HasMany
    {
        return $this->hasMany(ConcursoSource::class);
    }
}
