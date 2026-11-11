<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $ibge_id
 * @property string $uf
 * @property string $nome
 * @property string $nome_normalizado
 */
class Municipio extends Model
{
    protected $primaryKey = 'ibge_id';

    public $incrementing = false;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['ibge_id', 'uf', 'nome', 'nome_normalizado'];

    /** @return BelongsTo<Uf, $this> */
    public function estado(): BelongsTo
    {
        return $this->belongsTo(Uf::class, 'uf', 'sigla');
    }
}
