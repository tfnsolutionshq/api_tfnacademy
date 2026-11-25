<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Certificates;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RecordAssessmentRequest extends FormRequest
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
            'completion_percent' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'average_grade' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'capstone_approved' => ['sometimes', 'required', 'boolean'],
            'facilitator_recommended' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(array_keys($this->rules()))) {
                    $validator->errors()->add('completion_percent', 'Provide at least one value to record.');
                }
            },
        ];
    }
}
