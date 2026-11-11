<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $sigla
 * @property string $nome
 * @property int $ibge_id
 * @property string $regiao
 * @property bool $monitorada
 */
class Uf extends Model
{
    protected $primaryKey = 'sigla';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['sigla', 'nome', 'ibge_id', 'regiao', 'monitorada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['monitorada' => 'boolean', 'ibge_id' => 'integer'];
    }

    /** @return HasMany<Municipio, $this> */
    public function municipios(): HasMany
    {
        return $this->hasMany(Municipio::class, 'uf', 'sigla');
    }
}
