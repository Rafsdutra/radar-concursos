<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ToggleSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A rota já exige o middleware "admin".
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ativa' => ['required', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function active(): bool
    {
        return $this->boolean('ativa');
    }

    public function reason(): ?string
    {
        $reason = $this->validated('motivo');

        return is_string($reason) && $reason !== '' ? $reason : null;
    }
}
