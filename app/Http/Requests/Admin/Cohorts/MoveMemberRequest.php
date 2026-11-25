<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Cohorts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveMemberRequest extends FormRequest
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
            'target_cohort_id' => ['required', 'uuid', Rule::exists('cohorts', 'id')->whereNull('deleted_at')],
        ];
    }
}
