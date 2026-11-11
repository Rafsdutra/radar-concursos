<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\ConcursoEventType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $concurso_id
 * @property ConcursoEventType $type
 * @property array<string, mixed> $payload
 * @property int|null $source_id
 * @property CarbonInterface $occurred_at
 * @property CarbonInterface|null $dispatched_at
 */
class ConcursoEvent extends Model
{
    /** @var list<string> */
    protected $fillable = ['concurso_id', 'type', 'payload', 'source_id', 'occurred_at', 'dispatched_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ConcursoEventType::class,
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'dispatched_at' => 'datetime',
        ];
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
