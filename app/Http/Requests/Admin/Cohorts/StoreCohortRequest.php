<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Cohorts;

use App\Http\Requests\Admin\Concerns\ConvertsNairaToKobo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCohortRequest extends FormRequest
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
        return [
            'programme_id' => ['required', 'uuid', Rule::exists('programmes', 'id')->whereNull('deleted_at')],
            ...CohortRules::rules(creating: true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForCohort(): array
    {
        return CohortRules::toColumns($this->withKobo(['fee' => 'fee_kobo']));
    }
}
