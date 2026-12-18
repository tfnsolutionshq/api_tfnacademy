<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Applications;

use Illuminate\Foundation\Http\FormRequest;

class ChooseCohortRequest extends FormRequest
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
        return ['cohort_id' => ['required', 'string', 'uuid']];
    }
}
