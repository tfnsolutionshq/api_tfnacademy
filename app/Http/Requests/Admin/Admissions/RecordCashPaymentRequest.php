<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Admissions;

use App\Models\User;
use App\Rules\NairaAmount;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class RecordCashPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Keep raw amount string for validation; conversion happens in amountKobo().
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', new NairaAmount],
            'note' => ['nullable', 'string', 'max:500'],
            'collected_by' => ['nullable', 'uuid', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! User::query()->staff()->where('is_active', true)->whereKey($value)->exists()) {
                    $fail('Choose an active staff member.');
                }
            }],
        ];
    }

    public function amountKobo(): int
    {
        return Money::fromNairaString((string) $this->validated('amount'))->kobo();
    }

    public function collectedBy(): ?string
    {
        $id = $this->validated('collected_by');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
