<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Certificates;

use App\Enums\ProgrammeLevelKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueCertificateRequest extends FormRequest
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
            'enrolment_id' => ['required', 'uuid', Rule::exists('enrolments', 'id')],
            'level' => ['nullable', Rule::enum(ProgrammeLevelKind::class)],
        ];
    }
}
