<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\SourceRunStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $source_id
 * @property string $trigger
 * @property SourceRunStatus $status
 * @property CarbonInterface $started_at
 * @property CarbonInterface|null $finished_at
 * @property int|null $duration_ms
 * @property int $items_read
 * @property int $items_new
 * @property int $items_updated
 * @property int $items_skipped
 * @property int $errors_count
 * @property list<array{message: string, url?: string|null, at: string}> $errors
 * @property array<string, mixed>|null $cursor
 */
class SourceRun extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'source_id', 'trigger', 'status', 'started_at', 'finished_at', 'duration_ms',
        'items_read', 'items_new', 'items_updated', 'items_skipped', 'errors_count', 'errors', 'cursor',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SourceRunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'errors' => 'array',
            'cursor' => 'array',
        ];
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
