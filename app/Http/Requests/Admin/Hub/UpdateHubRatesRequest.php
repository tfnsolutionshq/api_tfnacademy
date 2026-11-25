<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Hub;

use App\Enums\HubPlan;
use App\Rules\NairaAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Rates are sent in naira, one field per plan; only the plans being changed.
 */
class UpdateHubRatesRequest extends FormRequest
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
        $rules = [];

        foreach (HubPlan::cases() as $plan) {
            $rules[$plan->value] = ['sometimes', 'required', new NairaAmount];
        }

        return $rules;
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(array_keys($this->rules()))) {
                    $validator->errors()->add('daily', 'Provide at least one rate.');
                }
            },
        ];
    }
}
