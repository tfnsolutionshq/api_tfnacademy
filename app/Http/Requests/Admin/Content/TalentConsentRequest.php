<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use Illuminate\Foundation\Http\FormRequest;

class TalentConsentRequest extends FormRequest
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
            'consent' => ['required', 'boolean'],
            // Where the written consent is filed.
            'note' => ['required_if_accepted:consent', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['note.required_if_accepted' => 'Say where the written consent is recorded.'];
    }
}
