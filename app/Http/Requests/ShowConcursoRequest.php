<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ShowConcursoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['perfil' => ['nullable', 'integer', 'min:1']];
    }

    /** Perfil de filtro escolhido (o padrão do usuário quando omitido). */
    public function profileId(): ?int
    {
        $id = $this->validated('perfil');

        return $id === null ? null : (int) $id;
    }
}
