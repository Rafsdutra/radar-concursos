<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\Calendar\CalendarQuery;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mes' => ['nullable', 'date_format:Y-m'],
            'escopo' => ['nullable', Rule::in(CalendarQuery::SCOPES)],
            'perfil' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function month(CarbonImmutable $today): CarbonImmutable
    {
        $m = $this->validated('mes');

        return is_string($m) ? (CarbonImmutable::createFromFormat('!Y-m', $m) ?: $today)->startOfMonth() : $today->startOfMonth();
    }

    public function scope(): string
    {
        $s = $this->validated('escopo');

        return is_string($s) ? $s : CalendarQuery::SCOPE_COMPATIVEIS;
    }

    public function profileId(): ?int
    {
        $p = $this->validated('perfil');

        return $p === null ? null : (int) $p;
    }
}
