<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Cohorts;

use App\Actions\Admin\Cohorts\EligibleFacilitators;
use App\Http\Requests\Admin\Concerns\ConvertsNairaToKobo;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCohortRequest extends FormRequest
{
    use ConvertsNairaToKobo;

    /**
     * Assigning a lead needs the same permission as the facilitator endpoint.
     */
    public function authorize(): bool
    {
        return ! $this->filled('lead_facilitator_id') || $this->user()?->can('cohorts.update') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'programme_id' => ['required', 'uuid', Rule::exists('programmes', 'id')->whereNull('deleted_at')],
            ...CohortRules::rules(creating: true),
            'lead_facilitator_id' => ['nullable', 'bail', 'uuid', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! app(EligibleFacilitators::class)->query()->whereKey($value)->exists()) {
                    $fail('Choose an active facilitator account.');
                }
            }],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForCohort(): array
    {
        $data = $this->withKobo(['fee' => 'fee_kobo']);
        unset($data['lead_facilitator_id']);

        return CohortRules::toColumns($data);
    }

    public function leadFacilitatorId(): ?string
    {
        $id = $this->validated('lead_facilitator_id');

        return is_string($id) ? $id : null;
    }
}
