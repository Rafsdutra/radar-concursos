<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Par de concursos que o admin marcou como "não são o mesmo" (concurso_a_id < concurso_b_id).
 *
 * @property int $id
 * @property int $concurso_a_id
 * @property int $concurso_b_id
 * @property int|null $dismissed_by
 */
class ConcursoDuplicateDismissal extends Model
{
    protected $fillable = ['concurso_a_id', 'concurso_b_id', 'dismissed_by'];
}
