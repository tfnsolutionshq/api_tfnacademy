<?php

declare(strict_types=1);

namespace App\Http\Requests\Consultations;

use App\Enums\LookupGroup;
use App\Models\LookupOption;
use App\Models\Programme;
use App\Rules\EmailAddress;
use App\Rules\GenericPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        foreach (['talent_id', 'talent_profile_id', 'talent_code', 'need', 'engagement_type', 'budget_range', 'message'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $trimmed = trim($value);
                if (in_array($field, ['talent_id', 'talent_profile_id', 'talent_code'], true) && $trimmed === '') {
                    $updates[$field] = null;
                } else {
                    $updates[$field] = $trimmed;
                }
            }
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'company' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', new GenericPhone],
            'need' => ['required', 'string', 'max:150'],
            'engagement_type' => ['required', 'string', Rule::in($this->enabledLabels(LookupGroup::EngagementTypes))],
            'budget_range' => ['required', 'string', Rule::in($this->enabledLabels(LookupGroup::BudgetRanges))],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'talent_id' => ['nullable', 'uuid'],
            'talent_profile_id' => ['nullable', 'uuid', 'exists:talent_profiles,id'],
            'talent_code' => ['nullable', 'string', 'max:30'],
            'consent' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter your name.',
            'name.min' => 'Enter your name.',
            'company.required' => 'Enter your company or organisation name.',
            'company.min' => 'Enter your company or organisation name.',
            'email.required' => 'Enter an email address like name@example.com.',
            'phone.required' => 'Enter a valid phone number with at least 8 digits.',
            'need.required' => 'Choose the skill area you need.',
            'engagement_type.required' => 'Choose an engagement type.',
            'engagement_type.in' => 'Choose one option.',
            'budget_range.required' => 'Choose a budget range.',
            'budget_range.in' => 'Choose one option.',
            'message.required' => 'Write a message of at least 10 characters.',
            'message.min' => 'Write a message of at least 10 characters.',
            'talent_id.uuid' => 'Talent reference must be a valid UUID.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('need')) {
                    return;
                }

                $need = $this->input('need');
                if (! is_string($need) || $need === '') {
                    return;
                }

                if (strcasecmp($need, 'Not sure yet') === 0) {
                    return;
                }

                $needle = strtolower(trim($need));
                $matchesProgramme = Programme::query()
                    ->published()
                    ->where(function ($query) use ($needle): void {
                        $query->whereRaw('LOWER(short_name) = ?', [$needle])
                            ->orWhereRaw('LOWER(slug) = ?', [$needle]);
                    })
                    ->exists();

                if (! $matchesProgramme) {
                    $validator->errors()->add('need', 'Choose a valid programme skill area or "Not sure yet".');
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    private function enabledLabels(LookupGroup $group): array
    {
        return LookupOption::query()
            ->forGroup($group)
            ->where('is_enabled', true)
            ->pluck('label')
            ->map(static fn (mixed $label): string => (string) $label)
            ->values()
            ->all();
    }
}
