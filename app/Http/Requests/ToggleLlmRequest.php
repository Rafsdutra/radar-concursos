<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ToggleLlmRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A rota já exige o middleware "admin".
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['ligada' => ['required', 'boolean']];
    }

    public function on(): bool
    {
        return $this->boolean('ligada');
    }
}
