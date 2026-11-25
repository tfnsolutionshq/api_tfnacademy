<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Scholarships;

use Illuminate\Foundation\Http\FormRequest;

class RecordTestScoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'score' => ['required', 'integer', 'min:0', 'max:100'],
        ];
    }

    public function score(): int
    {
        return (int) $this->validated('score');
    }
}
