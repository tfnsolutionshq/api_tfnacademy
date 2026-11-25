<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Roles;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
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
            'name' => [
                'required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9-]*$/',
                Rule::unique('roles', 'name')->where('guard_name', 'web'),
            ],
            'copy_from' => ['nullable', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'Use lowercase letters, numbers and hyphens only, starting with a letter (e.g. events-coordinator).',
            'name.unique' => 'A role with this name already exists.',
        ];
    }
}
