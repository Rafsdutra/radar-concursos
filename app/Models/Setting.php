<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Filtering\FilterCriteria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Configurações globais editáveis pelo dashboard (chave → JSON), com cache.
 *
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    public const string INTEREST_CRITERIA = 'interest_criteria';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['key', 'value'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    protected static function booted(): void
    {
        static::saved(fn(Setting $s) => Cache::forget("setting:{$s->key}"));
        static::deleted(fn(Setting $s) => Cache::forget("setting:{$s->key}"));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever("setting:{$key}", static fn() => static::query()->find($key)?->value) ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Critérios globais de interesse (listagem padrão e `matches_filter`). */
    public static function interestCriteria(): FilterCriteria
    {
        $value = static::get(self::INTEREST_CRITERIA);

        return is_array($value) ? FilterCriteria::fromArray($value) : FilterCriteria::defaults();
    }
}
