<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $concurso_id
 * @property int $source_id
 * @property string|null $external_id
 * @property string $url
 * @property string|null $title
 * @property string|null $raw_hash
 * @property string|null $raw_path
 * @property string|null $listing_hash
 * @property CarbonInterface $first_seen_at
 * @property CarbonInterface $last_seen_at
 */
class ConcursoSource extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'concurso_id', 'source_id', 'external_id', 'url', 'title', 'raw_hash', 'raw_path',
        'first_seen_at', 'last_seen_at', 'listing_hash',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    /** @return BelongsTo<Concurso, $this> */
    public function concurso(): BelongsTo
    {
        return $this->belongsTo(Concurso::class);
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
