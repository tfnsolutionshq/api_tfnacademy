<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Facilitators;

use App\Enums\FacilitatorRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignCohortRequest extends FormRequest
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
            'cohort_id' => ['required', 'uuid', Rule::exists('cohorts', 'id')],
            'role' => ['required', Rule::enum(FacilitatorRole::class)],
        ];
    }
}
