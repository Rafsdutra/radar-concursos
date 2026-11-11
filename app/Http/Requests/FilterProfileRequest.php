<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\Filtering\FilterProfileData;
use App\Http\Requests\Concerns\ValidatesFilterCriteria;
use Illuminate\Foundation\Http\FormRequest;

/** Criação/edição de perfil de filtro. */
final class FilterProfileRequest extends FormRequest
{
    use ValidatesFilterCriteria;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:80'],
            'notify' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            ...$this->criteriaRules(),
        ];
    }

    public function toData(): FilterProfileData
    {
        return new FilterProfileData(
            nome: (string) $this->validated('nome'),
            notify: $this->boolean('notify'),
            isDefault: $this->boolean('is_default'),
            criteria: $this->criteria(),
        );
    }
}
