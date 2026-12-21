<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Classroom;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Optional `cohort_id`, for a student who is in more than one cohort.
 */
class ClassroomRequest extends FormRequest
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
        return ['cohort_id' => ['sometimes', 'uuid']];
    }
}
