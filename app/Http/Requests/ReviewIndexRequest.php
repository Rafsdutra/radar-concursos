<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\Review\ReviewQueue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'motivo' => ['nullable', Rule::in([...ReviewQueue::REASONS, 'com_sugestao'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function reason(): ?string
    {
        $m = $this->validated('motivo');

        return is_string($m) && $m !== 'com_sugestao' ? $m : null;
    }

    public function onlyWithSuggestion(): bool
    {
        return $this->validated('motivo') === 'com_sugestao';
    }
}
