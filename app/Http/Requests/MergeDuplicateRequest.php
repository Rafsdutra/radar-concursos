<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Concursos\TitleSignals;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MergeDuplicateRequest extends FormRequest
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
            'keep' => ['required', 'integer', 'exists:concursos,id'],
            'absorb' => ['required', 'integer', 'different:keep', 'exists:concursos,id'],
            'tipo' => ['required', 'string', Rule::in([TitleSignals::TIPO_CONCURSO, TitleSignals::TIPO_SELETIVO])],
        ];
    }

    public function keepId(): int
    {
        return (int) $this->validated('keep');
    }

    public function absorbId(): int
    {
        return (int) $this->validated('absorb');
    }

    public function tipo(): string
    {
        return (string) $this->validated('tipo');
    }
}
