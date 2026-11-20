<?php

declare(strict_types=1);

namespace App\Http\Requests\Applications;

use App\Rules\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LookupApplicationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (! $this->filled('email') && $this->headers->has('X-Applicant-Email')) {
            $updates['email'] = $this->header('X-Applicant-Email');
        }

        if (! $this->filled('token') && $this->headers->has('X-Application-Token')) {
            $updates['token'] = $this->header('X-Application-Token');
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
            'email' => ['nullable', 'string', 'max:255', new EmailAddress],
            'token' => ['nullable', 'string', 'min:16', 'max:128'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hasEmail = $this->filled('email');
                $hasToken = $this->filled('token');

                if (! $hasEmail && ! $hasToken) {
                    $validator->errors()->add(
                        'email',
                        'Provide the applicant email address or verification token.',
                    );
                }
            },
        ];
    }

    public function applicantEmail(): ?string
    {
        $email = $this->validated('email');

        return is_string($email) && trim($email) !== '' ? trim($email) : null;
    }

    public function statusToken(): ?string
    {
        $token = $this->validated('token');

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }
}
