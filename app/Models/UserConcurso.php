<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\StatusPessoal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Acompanhamento pessoal de um concurso (favorito, status, anotações).
 *
 * @property int $id
 * @property int $user_id
 * @property int $concurso_id
 * @property-read Concurso $concurso (chave estrangeira obrigatória)
 * @property bool $favorito
 * @property StatusPessoal|null $status_pessoal
 * @property string|null $anotacoes
 */
class UserConcurso extends Pivot
{
    protected $table = 'user_concurso';

    public $incrementing = true;

    /** @var list<string> */
    protected $fillable = ['user_id', 'concurso_id', 'favorito', 'status_pessoal', 'anotacoes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['favorito' => 'boolean', 'status_pessoal' => StatusPessoal::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Concurso, $this> */
    public function concurso(): BelongsTo
    {
        return $this->belongsTo(Concurso::class);
    }
}
