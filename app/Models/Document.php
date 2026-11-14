<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\DocumentType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $concurso_id
 * @property DocumentType $tipo
 * @property string|null $titulo
 * @property string $url
 * @property string|null $hash
 * @property string|null $path
 * @property string|null $mime
 * @property int|null $size_bytes
 * @property string|null $texto
 * @property string|null $extractor
 * @property CarbonInterface|null $published_at
 * @property CarbonInterface|null $fetched_at
 * @property CarbonInterface|null $processed_at
 * @property int $attempts
 * @property string|null $error
 * @property string $status
 * @property string|null $llm_status queued | submitted | done | failed
 * @property string|null $llm_input text | pdf
 * @property string|null $llm_batch_id
 * @property CarbonInterface|null $llm_submitted_at
 */
class Document extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'concurso_id', 'tipo', 'titulo', 'url', 'hash', 'path', 'mime', 'size_bytes', 'texto',
        'extractor', 'published_at', 'fetched_at', 'processed_at', 'attempts', 'error', 'status',
        'llm_status', 'llm_input', 'llm_batch_id', 'llm_submitted_at',
    ];

    /** @var list<string> */
    protected $hidden = ['texto'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => DocumentType::class,
            'published_at' => 'date',
            'fetched_at' => 'datetime',
            'processed_at' => 'datetime',
            'llm_submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Concurso, $this> */
    public function concurso(): BelongsTo
    {
        return $this->belongsTo(Concurso::class);
    }
}
