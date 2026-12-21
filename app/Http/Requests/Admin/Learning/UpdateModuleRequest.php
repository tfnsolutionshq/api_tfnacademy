<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Learning;

use Illuminate\Foundation\Http\FormRequest;

class UpdateModuleRequest extends FormRequest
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
            'is_published' => ['sometimes', 'boolean'],
            'unlock_week' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:104'],
        ];
    }
}
