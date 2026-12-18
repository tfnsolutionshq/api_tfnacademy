<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Profile;

use App\Enums\LookupGroup;
use App\Models\LookupOption;
use App\Rules\FullName;
use App\Rules\NigerianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $states = LookupOption::query()->forGroup(LookupGroup::States)->where('is_enabled', true)->pluck('label')->all();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', new FullName],
            'phone' => ['sometimes', 'required', 'string', new NigerianPhone],
            'whatsapp' => ['sometimes', 'required', 'string', new NigerianPhone],
            'state' => ['sometimes', 'required', 'string', Rule::in($states)],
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
            'state.in' => 'Choose your state of residence.',
            'email.prohibited' => 'Your email address cannot be changed here.',
        ];
    }
}
