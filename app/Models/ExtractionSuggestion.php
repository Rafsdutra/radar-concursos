<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sugestão de extração (ex.: LLM) aguardando revisão humana.
 *
 * @property int $id
 * @property int $concurso_id
 * @property int|null $document_id
 * @property string $provider
 * @property string|null $model
 * @property array<string, mixed> $payload
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property string $status
 * @property CarbonInterface $created_at
 */
class ExtractionSuggestion extends Model
{
    /** @var list<string> */
    protected $fillable = ['concurso_id', 'document_id', 'provider', 'model', 'payload', 'input_tokens', 'output_tokens', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    /** @return BelongsTo<Concurso, $this> */
    public function concurso(): BelongsTo
    {
        return $this->belongsTo(Concurso::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
