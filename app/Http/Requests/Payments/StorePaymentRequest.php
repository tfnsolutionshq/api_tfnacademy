<?php

declare(strict_types=1);

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use App\Http\Requests\Payments\Concerns\ChecksPaymentProof;
use App\Rules\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    use ChecksPaymentProof;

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

        if ($this->has('promo_code') && is_string($this->input('promo_code'))) {
            $trimmed = trim($this->input('promo_code'));
            $updates['promo_code'] = $trimmed !== '' ? $trimmed : null;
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
            'method' => ['required', 'string', Rule::in([PaymentMethod::Online->value, PaymentMethod::Transfer->value])],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'callback_url' => ['nullable', 'url:http,https', 'max:500'],
            'email' => ['nullable', 'string', 'max:255', new EmailAddress],
            'token' => ['nullable', 'string', 'min:16', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'method.required' => 'Choose a payment method.',
            'method.*' => 'Choose either online payment or bank transfer.',
        ];
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from((string) $this->validated('method'));
    }

    public function promoCode(): ?string
    {
        $code = $this->validated('promo_code');

        return is_string($code) && trim($code) !== '' ? trim($code) : null;
    }

    public function callbackUrl(): ?string
    {
        $url = $this->validated('callback_url');

        return is_string($url) && trim($url) !== '' ? trim($url) : null;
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
