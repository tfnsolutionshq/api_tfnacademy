<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Sessions;

use App\Enums\SessionMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used for both create (POST) and partial update (PATCH). Cross-field rules live in SaveSession.
 */
class SaveSessionRequest extends FormRequest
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
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes', 'required'];

        return [
            'title' => [...$required, 'string', 'max:255'],
            'starts_at' => [...$required, 'date'],
            'ends_at' => [...$required, 'date'],
            'mode' => [...$required, Rule::enum(SessionMode::class)],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'link' => ['sometimes', 'nullable', 'url:https', 'max:500'],
        ];
    }
}
