<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Profile;

use App\Rules\FullName;
use App\Rules\NigerianPhone;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Every field is optional, but a field that is sent cannot be empty.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', new FullName],
            'phone' => ['sometimes', 'required', 'string', new NigerianPhone],
            'whatsapp' => ['sometimes', 'required', 'string', new NigerianPhone],
            'state' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter your first and last name.',
            'phone.required' => 'Enter a Nigerian number starting with 07, 08 or 09, or +234.',
            'whatsapp.required' => 'Enter a Nigerian number starting with 07, 08 or 09, or +234.',
            'state.required' => 'Choose your state of residence.',
            'state.max' => 'State of residence must be 100 characters or fewer.',
            'email.prohibited' => 'Your email address cannot be changed here.',
        ];
    }
}
