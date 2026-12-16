<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use App\Http\Requests\Admin\Concerns\ConvertsNairaToKobo;
use App\Rules\NairaAmount;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStandardFeeRequest extends FormRequest
{
    use ConvertsNairaToKobo;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['fee' => ['required', new NairaAmount(minNaira: 1, maxNaira: 100_000_000)]];
    }

    public function feeKobo(): int
    {
        return (int) $this->withKobo(['fee' => 'fee_kobo'])['fee_kobo'];
    }
}
