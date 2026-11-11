<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Enums\StatusPessoal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Favorito, status pessoal e anotações (cada campo é opcional: só o que veio muda). */
final class UpdateTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'favorito' => ['sometimes', 'boolean'],
            'status_pessoal' => ['sometimes', 'nullable', Rule::in(StatusPessoal::values())],
            'anotacoes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array{favorito?: bool, status_pessoal?: string|null, anotacoes?: string|null} */
    public function changes(): array
    {
        $changes = $this->validated();
        if (array_key_exists('favorito', $changes)) {
            $changes['favorito'] = $this->boolean('favorito');
        }

        /** @var array{favorito?: bool, status_pessoal?: string|null, anotacoes?: string|null} */
        return $changes;
    }
}
