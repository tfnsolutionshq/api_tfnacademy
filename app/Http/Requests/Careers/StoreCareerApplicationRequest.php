<?php

declare(strict_types=1);

namespace App\Http\Requests\Careers;

use App\Rules\EmailAddress;
use App\Rules\FullName;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;

class StoreCareerApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (! $this->has('role_code') && $this->has('role')) {
            $updates['role_code'] = $this->input('role');
        }

        $roleCode = $updates['role_code'] ?? $this->input('role_code');
        if (is_string($roleCode)) {
            $updates['role_code'] = strtolower(trim($roleCode));
        }

        if ($this->has('link') && is_string($this->input('link'))) {
            $trimmedLink = trim($this->input('link'));
            $updates['link'] = $trimmedLink === '' ? null : $trimmedLink;
        }

        if ($this->has('message') && is_string($this->input('message'))) {
            $updates['message'] = trim($this->input('message'));
        }

        if ($this->has('consent') && is_string($this->input('consent'))) {
            $parsed = filter_var($this->input('consent'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $updates['consent'] = $parsed;
            }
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
            'role_code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/i'],
            'name' => ['required', 'string', 'max:255', new FullName],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', new GenericPhone],
            'link' => ['nullable', 'string', 'url:http,https', 'max:500'],
            'cv' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'consent' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role_code.required' => 'Choose a role or general application.',
            'role_code.regex' => 'Choose a valid role code.',
            'name.required' => 'Enter your first and last name.',
            'email.required' => 'Enter an email address like name@example.com.',
            'phone.required' => 'Enter a valid phone number with at least 8 digits.',
            'link.url' => 'Enter a valid link starting with http:// or https://.',
            'cv.file' => 'Upload a valid CV file.',
            'cv.max' => 'CV must not be larger than 5 MB.',
            'cv.mimes' => 'CV must be a PDF or Word document (DOC or DOCX).',
            'message.required' => 'Write a message of at least 10 characters.',
            'message.min' => 'Write a message of at least 10 characters.',
        ];
    }
}
