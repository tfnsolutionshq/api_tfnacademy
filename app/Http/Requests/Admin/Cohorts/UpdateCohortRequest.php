<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Cohorts;

use App\Http\Requests\Admin\Concerns\ConvertsNairaToKobo;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCohortRequest extends FormRequest
{
    use ConvertsNairaToKobo;

    /**
     * Changing capacity is a seat operation and needs its own permission.
     */
    public function authorize(): bool
    {
        return ! $this->has('capacity') || (bool) $this->user()?->can('cohorts.manage-seats');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return CohortRules::rules(creating: false);
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForCohort(): array
    {
        return CohortRules::toColumns($this->withKobo(['fee' => 'fee_kobo']));
    }
}
