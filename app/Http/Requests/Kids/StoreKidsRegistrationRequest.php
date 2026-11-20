<?php

declare(strict_types=1);

namespace App\Http\Requests\Kids;

use App\Enums\LookupGroup;
use App\Models\KidsProgramme;
use App\Models\LookupOption;
use App\Rules\EmailAddress;
use App\Rules\FullName;
use App\Rules\NigerianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreKidsRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (! $this->has('programme') && $this->has('programme_slug')) {
            $updates['programme'] = $this->input('programme_slug');
        }

        $programme = $updates['programme'] ?? $this->input('programme');
        if (is_string($programme)) {
            $updates['programme'] = trim($programme);
        }

        if (is_string($this->input('age_group'))) {
            $updates['age_group'] = trim((string) $this->input('age_group'));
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
            'parent_name' => ['required', 'string', 'max:255', new FullName],
            'child_first_name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', new NigerianPhone],
            'age_group' => ['required', 'string', Rule::in($this->enabledAgeGroups())],
            'programme' => ['required', 'string', 'max:150'],
            'consent' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_name.required' => "Enter the parent or guardian's first and last name.",
            'child_first_name.required' => "Enter your child's first name.",
            'child_first_name.min' => "Enter your child's first name.",
            'email.required' => 'Enter an email address like name@example.com.',
            'phone.required' => 'Enter a Nigerian number starting with 07, 08 or 09, or +234.',
            'age_group.required' => 'Choose an age group.',
            'age_group.in' => 'Choose an age group.',
            'programme.required' => 'Choose a Kids & Teens programme.',
            'consent.required' => 'Please confirm your consent to continue.',
            'consent.accepted' => 'Please confirm your consent to continue.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('programme')) {
                    return;
                }

                $programmeInput = $this->input('programme');
                if (! is_string($programmeInput) || $programmeInput === '') {
                    return;
                }

                $needle = strtolower(trim($programmeInput));
                $exists = KidsProgramme::query()
                    ->active()
                    ->where(function ($query) use ($needle): void {
                        $query->whereRaw('LOWER(slug) = ?', [$needle])
                            ->orWhereRaw('LOWER(name) = ?', [$needle]);
                    })
                    ->exists();

                if (! $exists) {
                    $validator->errors()->add('programme', 'Selected Kids & Teens programme is not available.');
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    private function enabledAgeGroups(): array
    {
        return LookupOption::query()
            ->forGroup(LookupGroup::KidsAgeGroups)
            ->where('is_enabled', true)
            ->pluck('label')
            ->map(static fn (mixed $label): string => (string) $label)
            ->values()
            ->all();
    }
}
