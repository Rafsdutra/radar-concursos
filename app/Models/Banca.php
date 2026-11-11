<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BancaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nome
 * @property string|null $sigla
 * @property string $slug
 * @property string|null $site
 * @property list<string> $aliases
 * @property list<string> $ufs_atuacao
 * @property bool $ativa
 * @property string|null $observacoes
 */
class Banca extends Model
{
    /** @use HasFactory<BancaFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['nome', 'sigla', 'slug', 'site', 'aliases', 'ufs_atuacao', 'ativa', 'observacoes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aliases' => 'array', 'ufs_atuacao' => 'array', 'ativa' => 'boolean'];
    }

    /** @return HasMany<Concurso, $this> */
    public function concursos(): HasMany
    {
        return $this->hasMany(Concurso::class);
    }

    /** @return HasMany<Source, $this> */
    public function sources(): HasMany
    {
        return $this->hasMany(Source::class);
    }
}
