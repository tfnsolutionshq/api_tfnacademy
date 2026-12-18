<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Payments;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** There is deliberately no amount field: anything sent is ignored. */
class StartPaymentRequest extends FormRequest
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
            'method' => ['required', 'string', Rule::in(['online', 'transfer', 'cash'])],
            'callback_url' => ['nullable', 'url:http,https', 'max:500'],
        ];
    }
}
