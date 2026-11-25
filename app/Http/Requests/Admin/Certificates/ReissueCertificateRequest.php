<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Certificates;

use App\Enums\ProgrammeLevelKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReissueCertificateRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'holder_name' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', Rule::enum(ProgrammeLevelKind::class)],
        ];
    }
}
