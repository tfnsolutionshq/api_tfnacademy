<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Notifications;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Exactly one of `cohort_id` (its active students) or `student_ids`.
 */
class SendTemplateRequest extends FormRequest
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
            'cohort_id' => ['required_without:student_ids', 'prohibits:student_ids', 'uuid', Rule::exists('cohorts', 'id')->whereNull('deleted_at')],
            'student_ids' => ['required_without:cohort_id', 'array', 'min:1', 'max:200'],
            'student_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
