<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Finance;

use App\Enums\PromoCodeType;
use App\Models\PromoCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePromoCodeRequest extends FormRequest
{
    use PromoCodeRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => PromoCode::normalizeCode($this->input('code'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = PromoCodeType::tryFrom((string) $this->input('type'));

        return [
            // The SCH- prefix is reserved for codes issued by scholarship awards.
            'code' => ['required', 'string', 'regex:/^(?!SCH-)[A-Z0-9][A-Z0-9-]{2,49}$/', Rule::unique('promo_codes', 'code')],
            'type' => ['required', Rule::enum(PromoCodeType::class)],
            'value' => ['required', ...$this->valueRules($type)],
            'is_active' => ['sometimes', 'boolean'],
            ...$this->commonRules(),
            'expires_at' => ['nullable', 'date', 'after:'.($this->input('starts_at') ? 'starts_at' : 'now')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Use 3 to 50 letters, numbers and hyphens. Codes starting SCH- are reserved.',
            'code.unique' => 'That code already exists.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForCreate(): array
    {
        $type = PromoCodeType::from((string) $this->validated('type'));

        return [
            'code' => (string) $this->validated('code'),
            'type' => $type,
            ...($this->has('is_active') ? ['is_active' => $this->boolean('is_active')] : []),
            ...$this->columns($type),
        ];
    }
}
