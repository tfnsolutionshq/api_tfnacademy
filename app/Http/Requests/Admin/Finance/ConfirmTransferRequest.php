<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Finance;

use App\Rules\NairaAmount;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmTransferRequest extends FormRequest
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
            'narration' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function amountKobo(): ?int
    {
        $amount = $this->validated('amount');

        return $amount === null ? null : Money::fromNairaString($amount)->kobo();
    }

    public function narration(): ?string
    {
        $narration = $this->validated('narration');

        return is_string($narration) && trim($narration) !== '' ? trim($narration) : null;
    }
}
