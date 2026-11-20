<?php

declare(strict_types=1);

namespace App\Http\Requests\Applications;

use App\Enums\ApplicationType;
use App\Enums\LookupGroup;
use App\Models\LookupOption;
use App\Models\Programme;
use App\Models\Scholarship;
use App\Rules\DateOfBirth;
use App\Rules\EmailAddress;
use App\Rules\FullName;
use App\Rules\NigerianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreApplicationRequest extends FormRequest
{
    private ?Programme $resolvedProgramme = null;

    private bool $programmeResolved = false;

    private ?Scholarship $resolvedScholarship = null;

    private bool $scholarshipResolved = false;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('programme_slug') && is_string($this->input('programme_slug'))) {
            $updates['programme_slug'] = trim($this->input('programme_slug'));
        }

        if ($this->has('scholarship_code') && is_string($this->input('scholarship_code'))) {
            $trimmed = strtolower(trim($this->input('scholarship_code')));
            $updates['scholarship_code'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('environment') && is_string($this->input('environment'))) {
            $updates['environment'] = strtolower(trim($this->input('environment')));
        }

        if ($this->has('type') && is_string($this->input('type'))) {
            $updates['type'] = strtolower(trim($this->input('type')));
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
        $isScholarship = $this->input('type') === ApplicationType::Scholarship->value;
        $programme = $this->programme();
        $scholarship = $isScholarship ? $this->scholarship() : null;

        $hasTwoLevels = $programme !== null && $programme->levels->count() >= 2;
        $dob = $this->input('dob');
        $age = is_string($dob) ? DateOfBirth::age($dob) : null;
        $isMinor = $age !== null && $age < 18;
        $requiresFinancial = $scholarship !== null && $scholarship->requires_financial_circumstances;

        $startingPointLabels = $this->enabledLabels(LookupGroup::StartingPoints);

        return [
            'type' => ['required', 'string', Rule::enum(ApplicationType::class)],
            'scholarship_code' => $isScholarship ? ['required', 'string', 'max:50'] : ['nullable', 'string', 'max:50'],
            'programme_slug' => ['required', 'string', 'max:100'],
            'starting_point' => $hasTwoLevels
                ? ['required', 'string', Rule::in($startingPointLabels)]
                : ['nullable', 'string', Rule::in($startingPointLabels)],
            'name' => ['required', 'string', 'max:255', new FullName],
            'gender' => ['required', 'string', Rule::in($this->enabledLabels(LookupGroup::Genders))],
            'dob' => ['required', 'string', new DateOfBirth],
            'guardian_name' => $isMinor
                ? ['required', 'string', 'max:255', new FullName]
                : ['nullable', 'string', 'max:255', new FullName],
            'guardian_phone' => $isMinor
                ? ['required', 'string', new NigerianPhone]
                : ['nullable', 'string', new NigerianPhone],
            'email' => ['required', 'string', 'max:255', new EmailAddress],
            'phone' => ['required', 'string', new NigerianPhone],
            'whatsapp' => ['nullable', 'string', new NigerianPhone],
            'state' => ['required', 'string', Rule::in($this->enabledLabels(LookupGroup::States))],
            'address' => ['required', 'string', 'min:3', 'max:500'],
            'education_level' => ['required', 'string', Rule::in($this->enabledLabels(LookupGroup::EducationLevels))],
            'current_status' => ['required', 'string', Rule::in($this->enabledLabels(LookupGroup::CurrentStatuses))],
            'heard_about' => ['nullable', 'string', Rule::in($this->enabledLabels(LookupGroup::HeardAboutOptions))],
            'environment' => ['required', 'string', 'max:30'],
            'consent' => ['required', 'accepted'],
            'motivation' => $isScholarship
                ? ['required', 'string', 'min:30', 'max:5000']
                : ['nullable', 'string', 'max:5000'],
            'supporting_info' => $isScholarship
                ? ['required', 'string', 'min:10', 'max:5000']
                : ['nullable', 'string', 'max:5000'],
            'financial_circumstances' => $isScholarship && $requiresFinancial
                ? ['required', 'string', 'min:10', 'max:5000']
                : ['nullable', 'string', 'max:5000'],
            'document' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Choose either paid or scholarship application.',
            'type.Illuminate\Validation\Rules\Enum' => 'Choose either paid or scholarship application.',
            'scholarship_code.required' => 'Choose a scholarship to apply for.',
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
            'address.required' => 'Enter your address or city.',
            'address.min' => 'Enter your address or city.',
            'education_level.required' => 'Choose your highest level of education.',
            'education_level.in' => 'Choose your highest level of education.',
            'current_status.required' => 'Choose your current status.',
            'current_status.in' => 'Choose your current status.',
            'heard_about.in' => 'Choose one option.',
            'environment.required' => 'Choose a training environment.',
            'consent.required' => 'Please confirm your consent to continue.',
            'consent.accepted' => 'Please confirm your consent to continue.',
            'motivation.required' => 'Tell us why you are applying for this scholarship.',
            'motivation.min' => 'Write at least 30 characters explaining your motivation.',
            'supporting_info.required' => 'Provide the supporting information requested for this scholarship.',
            'supporting_info.min' => 'Write at least 10 characters of supporting information.',
            'financial_circumstances.required' => 'Describe your financial circumstances for this bursary.',
            'financial_circumstances.min' => 'Write at least 10 characters describing your financial circumstances.',
            'document.file' => 'Upload a valid supporting document.',
            'document.max' => 'Supporting document must not be larger than 5 MB.',
            'document.mimes' => 'Supporting document must be a PDF, Word document (DOC/DOCX), or image (JPG, PNG, WEBP).',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateProgrammeExists($validator);
                $this->validateEnvironment($validator);
                $this->validateScholarshipAndEligibility($validator);
            },
        ];
    }

    private function validateProgrammeExists(Validator $validator): void
    {
        $slug = $this->input('programme_slug');
        if (! is_string($slug) || $slug === '') {
            return;
        }

        if ($this->programme() === null) {
            $validator->errors()->add('programme_slug', 'Selected programme is not available.');
        }
    }

    private function validateEnvironment(Validator $validator): void
    {
        $envCode = $this->input('environment');
        if (! is_string($envCode) || $envCode === '') {
            return;
        }

        $option = LookupOption::query()
            ->forGroup(LookupGroup::TrainingEnvironments)
            ->where('code', $envCode)
            ->first();

        if ($envCode === 'remote' || ($option !== null && ! $option->is_enabled)) {
            $validator->errors()->add(
                'environment',
                'Remote / online training is coming soon. Please choose in-person training.',
            );

            return;
        }

        if ($option === null) {
            $validator->errors()->add('environment', 'Choose an available training environment.');
        }
    }

    private function validateScholarshipAndEligibility(Validator $validator): void
    {
        if ($this->input('type') !== ApplicationType::Scholarship->value) {
            return;
        }

        $code = $this->input('scholarship_code');
        if (! is_string($code) || $code === '') {
            return;
        }

        $scholarship = $this->scholarship();
        if ($scholarship === null) {
            $validator->errors()->add('scholarship_code', 'Selected scholarship is not available.');

            return;
        }

        $rule = $scholarship->eligibility_rule;
        if (! is_array($rule) || ! isset($rule['type'])) {
            return;
        }

        $dob = $this->input('dob');
        $age = is_string($dob) ? DateOfBirth::age($dob) : null;

        if ($rule['type'] === 'age_range' && $age !== null && ! $validator->errors()->has('dob')) {
            $min = (int) ($rule['min'] ?? 0);
            $max = (int) ($rule['max'] ?? 100);

            if ($age < $min || $age > $max) {
                $validator->errors()->add(
                    'dob',
                    sprintf('%s is open to applicants aged %d to %d.', $scholarship->name, $min, $max),
                );
            }
        }

        if ($rule['type'] === 'max_age_exclusive' && $age !== null && ! $validator->errors()->has('dob')) {
            $maxExclusive = (int) ($rule['value'] ?? 18);

            if ($age >= $maxExclusive) {
                $validator->errors()->add(
                    'dob',
                    sprintf('%s is only open to applicants under %d.', $scholarship->name, $maxExclusive),
                );
            }
        }

        if ($rule['type'] === 'gender' && ! $validator->errors()->has('gender')) {
            $requiredGender = (string) ($rule['equals'] ?? '');
            $gender = $this->input('gender');

            if (is_string($gender) && $requiredGender !== '' && strcasecmp($gender, $requiredGender) !== 0) {
                $validator->errors()->add(
                    'gender',
                    sprintf('%s is open to %s applicants only.', $scholarship->name, strtolower($requiredGender)),
                );
            }
        }
    }

    private function programme(): ?Programme
    {
        if ($this->programmeResolved) {
            return $this->resolvedProgramme;
        }

        $this->programmeResolved = true;
        $slug = $this->input('programme_slug');

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $this->resolvedProgramme = Programme::query()
            ->published()
            ->with('levels')
            ->where('slug', $slug)
            ->first();

        return $this->resolvedProgramme;
    }

    private function scholarship(): ?Scholarship
    {
        if ($this->scholarshipResolved) {
            return $this->resolvedScholarship;
        }

        $this->scholarshipResolved = true;
        $code = $this->input('scholarship_code');

        if (! is_string($code) || $code === '') {
            return null;
        }

        $this->resolvedScholarship = Scholarship::query()
            ->active()
            ->where('code', $code)
            ->first();

        return $this->resolvedScholarship;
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
