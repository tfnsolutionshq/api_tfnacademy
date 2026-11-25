<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Staff;

use App\Models\User;
use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffRequest extends FormRequest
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
        $staff = $this->route('staff');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'string', 'max:255', new EmailAddress,
                Rule::unique('users', 'email')->ignore($staff instanceof User ? $staff->getKey() : null),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', new GenericPhone],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'A user with this email address already exists.',
        ];
    }
}
