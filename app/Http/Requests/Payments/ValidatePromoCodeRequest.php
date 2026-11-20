<?php

declare(strict_types=1);

namespace App\Http\Requests\Payments;

use Illuminate\Foundation\Http\FormRequest;

class ValidatePromoCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('code') && is_string($this->input('code'))) {
            $updates['code'] = trim($this->input('code'));
        }

        if (! $this->filled('application_reference') && $this->filled('reference')) {
            $updates['application_reference'] = trim((string) $this->input('reference'));
        } elseif ($this->has('application_reference') && is_string($this->input('application_reference'))) {
            $updates['application_reference'] = trim($this->input('application_reference'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'application_reference' => ['required', 'string', 'max:32'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Enter a discount code.',
            'code.string' => 'Enter a discount code.',
            'application_reference.required' => 'Provide your application reference.',
        ];
    }
}
