<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\Esfera;
use App\Domain\Enums\Poder;
use App\Domain\Normalization\OrgaoClassifier;
use Database\Factories\OrgaoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nome
 * @property string $nome_normalizado
 * @property string|null $sigla
 * @property Esfera $esfera
 * @property Poder $poder
 * @property string|null $uf
 * @property int|null $municipio_id
 */
class Orgao extends Model
{
    /** @use HasFactory<OrgaoFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['nome', 'nome_normalizado', 'sigla', 'esfera', 'poder', 'uf', 'municipio_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['esfera' => Esfera::class, 'poder' => Poder::class];
    }

    protected static function booted(): void
    {
        static::saving(function (Orgao $orgao): void {
            // Chave canônica usada na deduplicação ("PMC - Prefeitura Municipal de Curitiba" → "prefeitura de curitiba")
            $orgao->nome_normalizado = OrgaoClassifier::canonical($orgao->nome);
        });
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id', 'ibge_id');
    }

    /** @return HasMany<Concurso, $this> */
    public function concursos(): HasMany
    {
        return $this->hasMany(Concurso::class);
    }
}
