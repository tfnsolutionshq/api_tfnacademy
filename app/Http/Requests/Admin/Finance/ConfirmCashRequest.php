<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Finance;

use App\Rules\NairaAmount;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmCashRequest extends FormRequest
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
            'amount' => ['nullable', new NairaAmount],
            'note' => ['nullable', 'string', 'max:500'],
            'collected_by' => ['nullable', 'uuid', 'exists:users,id'],
        ];
    }

    public function amountKobo(): ?int
    {
        $amount = $this->validated('amount');

        return $amount === null ? null : Money::fromNairaString($amount)->kobo();
    }
}
