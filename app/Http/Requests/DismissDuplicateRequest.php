<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class DismissDuplicateRequest extends FormRequest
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
            'a' => ['required', 'integer', 'exists:concursos,id'],
            'b' => ['required', 'integer', 'different:a', 'exists:concursos,id'],
        ];
    }

    public function a(): int
    {
        return (int) $this->validated('a');
    }

    public function b(): int
    {
        return (int) $this->validated('b');
    }
}
