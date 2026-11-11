<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class MunicipioSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:60'],
            'uf' => ['nullable', 'array'],
            'uf.*' => ['string', 'size:2'],
        ];
    }

    public function term(): string
    {
        return (string) $this->validated('q');
    }

    /** @return list<string> */
    public function ufs(): array
    {
        return array_values(array_map(static fn($uf) => mb_strtoupper((string) $uf), (array) $this->validated('uf', [])));
    }
}
