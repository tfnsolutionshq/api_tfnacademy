<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Quizzes;

use Illuminate\Foundation\Http\FormRequest;

class QuizSettingsRequest extends FormRequest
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
            'time_limit_minutes' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:240'],
            'pass_percent' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:100'],
            // Empty means unlimited attempts.
            'max_attempts' => ['sometimes', 'nullable', 'integer:strict', 'min:1', 'max:20'],
            'allow_review' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
