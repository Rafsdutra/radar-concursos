<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Enums\Esfera;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cadastro manual pela URL do edital ou da página do concurso. */
final class RegisterConcursoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'url' => ['required', 'url:http,https', 'max:2048'],
            'orgao' => ['required', 'string', 'min:3', 'max:255'],
            'uf' => ['required', 'string', 'size:2', 'exists:ufs,sigla'],
            'municipio' => ['nullable', 'string', 'max:120'],
            'titulo' => ['nullable', 'string', 'max:255'],
            'esfera' => ['nullable', Rule::in(Esfera::values())],
        ];
    }

    public function esfera(): ?Esfera
    {
        return Esfera::tryFrom((string) $this->validated('esfera'));
    }

    public function optional(string $key): ?string
    {
        $v = $this->validated($key);

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
