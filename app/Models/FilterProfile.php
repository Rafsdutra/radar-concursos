<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Filtering\FilterCriteria;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $nome
 * @property array<string, mixed> $criteria
 * @property bool $is_default
 * @property bool $notify
 * @property-read FilterCriteria $filter_criteria
 */
class FilterProfile extends Model
{
    /** @var list<string> */
    protected $fillable = ['user_id', 'nome', 'criteria', 'is_default', 'notify'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['criteria' => 'array', 'is_default' => 'boolean', 'notify' => 'boolean'];
    }

    /** @return Attribute<FilterCriteria, never> */
    protected function filterCriteria(): Attribute
    {
        return Attribute::get(fn(): FilterCriteria => FilterCriteria::fromArray($this->criteria));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
