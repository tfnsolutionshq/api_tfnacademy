<?php

declare(strict_types=1);

namespace App\Http\Requests\Applicant\Waitlist;

use App\Enums\LookupGroup;
use App\Enums\TrainingEnvironment;
use App\Models\LookupOption;
use App\Models\Programme;
use App\Rules\DateOfBirth;
use App\Rules\EmailAddress;
use App\Rules\FullName;
use App\Rules\NigerianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The application form's personal fields, with the same rules and messages, without address, education,
 * current status, payment or scholarship fields.
 */
class JoinWaitlistRequest extends FormRequest
{
    private ?Programme $resolvedProgramme = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['programme_slug', 'environment'] as $key) {
            $value = $this->input($key);

            if (is_string($value)) {
                $this->merge([$key => $key === 'environment' ? strtolower(trim($value)) : trim($value)]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $hasTwoLevels = $this->programme()?->levels->count() >= 2;
        $dob = $this->input('dob');
        $age = is_string($dob) ? DateOfBirth::age($dob) : null;
        $guardian = $age !== null && $age < 18 ? 'required' : 'nullable';

        return [
            'programme_slug' => ['required', 'string', 'max:100'],
            'starting_point' => [$hasTwoLevels ? 'required' : 'nullable', 'string', Rule::in($this->enabledLabels(LookupGroup::StartingPoints))],
            'name' => ['required', 'string', 'max:255', new FullName],
            'gender' => ['required', 'string', Rule::in($this->enabledLabels(LookupGroup::Genders))],
            'dob' => ['required', 'string', new DateOfBirth],
            'guardian_name' => [$guardian, 'string', 'max:255', new FullName],
            'guardian_phone' => [$guardian, 'string', new NigerianPhone],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', new NigerianPhone],
            'whatsapp' => ['nullable', 'string', new NigerianPhone],
            'state' => ['required', 'string', 'max:100'],
            'heard_about' => ['nullable', 'string', Rule::in($this->enabledLabels(LookupGroup::HeardAboutOptions))],
            'environment' => ['required', 'string', 'max:30'],
            'consent' => ['required', 'accepted'],
            'marketing_consent' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'programme_slug.required' => 'Choose a programme.',
            'starting_point.required' => 'Choose your starting point.',
            'starting_point.in' => 'Choose one option.',
            'name.required' => 'Enter your first and last name.',
            'gender.required' => 'Choose one option.',
            'gender.in' => 'Choose one option.',
            'dob.required' => 'Enter your date of birth.',
            'guardian_name.required' => "Enter your parent or guardian's full name.",
            'guardian_phone.required' => 'Enter a parent or guardian phone number.',
            'email.required' => 'Enter an email address like name@example.com.',
            'phone.required' => 'Enter a Nigerian number starting with 07, 08 or 09, or +234.',
            'state.required' => 'Choose your state of residence.',
            'state.in' => 'Choose your state of residence.',
            'heard_about.in' => 'Choose one option.',
            'environment.required' => 'Choose a training environment.',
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
                if (is_string($this->input('programme_slug')) && $this->input('programme_slug') !== '' && $this->programme() === null) {
                    $validator->errors()->add('programme_slug', 'Selected programme is not available.');
                }

                $this->validateEnvironment($validator);
            },
        ];
    }

    private function validateEnvironment(Validator $validator): void
    {
        $code = $this->input('environment');

        if (! is_string($code) || $code === '') {
            return;
        }

        // The waitlist accepts both environments, including remote, even while remote is switched off for applications.
        $known = TrainingEnvironment::tryFrom($code) !== null
            || LookupOption::query()->forGroup(LookupGroup::TrainingEnvironments)->where('code', $code)->exists();

        if (! $known) {
            $validator->errors()->add('environment', 'Choose an available training environment.');
        }
    }

    private function programme(): ?Programme
    {
        $slug = $this->input('programme_slug');

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        return $this->resolvedProgramme ??= Programme::query()->published()->with('levels')->where('slug', $slug)->first();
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
