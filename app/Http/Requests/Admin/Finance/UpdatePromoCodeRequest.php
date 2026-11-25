<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Finance;

use App\Models\PromoCode;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePromoCodeRequest extends FormRequest
{
    use PromoCodeRules;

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
            // Fixed once created, so past payments stay explainable.
            'code' => ['prohibited'],
            'type' => ['prohibited'],
            'value' => ['sometimes', 'required', ...$this->valueRules($this->promoCode()->type)],
            ...$this->commonRules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForUpdate(): array
    {
        return $this->columns($this->promoCode()->type);
    }

    private function promoCode(): PromoCode
    {
        /** @var PromoCode $code */
        $code = $this->route('promoCode');

        return $code;
    }
}
