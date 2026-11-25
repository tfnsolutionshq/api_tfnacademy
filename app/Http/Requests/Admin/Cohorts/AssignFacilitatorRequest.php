<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Cohorts;

use App\Enums\FacilitatorRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignFacilitatorRequest extends FormRequest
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
            'user_id' => ['required', 'uuid'],
            'role' => ['required', Rule::enum(FacilitatorRole::class)],
        ];
    }
}
