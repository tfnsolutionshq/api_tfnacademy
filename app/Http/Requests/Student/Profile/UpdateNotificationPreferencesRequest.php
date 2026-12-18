<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationPreferencesRequest extends FormRequest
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
            'email' => ['required', 'boolean'],
            'whatsapp' => ['required', 'boolean'],
            'in_app' => ['required', 'boolean'],
        ];
    }
}
