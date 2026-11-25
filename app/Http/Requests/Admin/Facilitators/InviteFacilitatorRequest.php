<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Facilitators;

use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteFacilitatorRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'max:255', new EmailAddress, Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20', new GenericPhone],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['email.unique' => 'A user with this email address already exists.'];
    }
}
