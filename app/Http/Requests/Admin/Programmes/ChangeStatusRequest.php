<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Programmes;

use App\Enums\ProgrammeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends FormRequest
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
        return ['status' => ['required', Rule::enum(ProgrammeStatus::class)]];
    }
}
