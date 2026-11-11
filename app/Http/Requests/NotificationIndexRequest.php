<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class NotificationIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'filtro' => ['nullable', 'in:todas,nao_lidas'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function onlyUnread(): bool
    {
        return $this->validated('filtro') === 'nao_lidas';
    }
}
