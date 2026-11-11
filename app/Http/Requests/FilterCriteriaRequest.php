<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFilterCriteria;
use Illuminate\Foundation\Http\FormRequest;

/** Só o bloco de critérios: prévia de perfis e edição dos critérios globais. */
final class FilterCriteriaRequest extends FormRequest
{
    use ValidatesFilterCriteria;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->criteriaRules();
    }
}
