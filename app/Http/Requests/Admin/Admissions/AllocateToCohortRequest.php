<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Admissions;

use Illuminate\Foundation\Http\FormRequest;

class AllocateToCohortRequest extends FormRequest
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
            'cohort_id' => ['required', 'uuid', 'exists:cohorts,id'],
        ];
    }
}
