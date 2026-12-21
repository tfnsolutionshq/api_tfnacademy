<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Scholarship;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `option` is the position of the chosen option in the order the applicant was shown (0 is the first). Whole numbers
 * only; whether it is one of this question's options is checked against the stored attempt.
 */
class SaveAnswerRequest extends FormRequest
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
        return ['option' => ['required', 'integer:strict', 'min:0', 'max:5']];
    }
}
