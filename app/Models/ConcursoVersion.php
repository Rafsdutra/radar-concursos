<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot imutável do estado normalizado de um concurso.
 *
 * @property int $id
 * @property int $concurso_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property string $hash
 * @property int|null $source_id
 * @property CarbonInterface $created_at
 */
class ConcursoVersion extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['concurso_id', 'version', 'snapshot', 'hash', 'source_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    /** @return BelongsTo<Concurso, $this> */
    public function concurso(): BelongsTo
    {
        return $this->belongsTo(Concurso::class);
    }
}
