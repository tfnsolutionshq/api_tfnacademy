<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Students;

use App\Actions\Admin\Students\StudentApplications;
use App\Enums\ApplicationStatus;
use App\Enums\LookupGroup;
use App\Enums\TrainingEnvironment;
use App\Models\Application;
use App\Models\LookupOption;
use App\Models\Programme;
use App\Models\User;
use App\Rules\DateOfBirth;
use App\Rules\FullName;
use App\Rules\NigerianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Applicant details follow the public application form. Anything left out is taken from the student's
 * latest application; consent must always be confirmed. Allocating an already-paid student needs
 * only the programme and cohort.
 */
class EnrolStudentRequest extends FormRequest
{
    private const REUSABLE = [
        'gender', 'guardian_name', 'guardian_phone', 'phone', 'whatsapp', 'state', 'address',
        'education_level', 'current_status', 'heard_about',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $student = $this->student();
        $previous = app(StudentApplications::class)->query($student)->latest()->first();
        $defaults = $previous !== null ? $this->detailsOf($previous) : [];
        $defaults['phone'] ??= $student->phone;

        $missing = array_filter(
            $defaults,
            fn (mixed $value, string $key): bool => $value !== null && ! $this->filled($key),
            ARRAY_FILTER_USE_BOTH,
        );

        $this->merge([...$missing, 'name' => $student->name]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'programme_id' => ['required', 'uuid'],
            'cohort_id' => ['nullable', 'uuid', Rule::exists('cohorts', 'id')],
        ];

        if ($this->allocatesPaidStudent()) {
            return $rules;
        }

        $programme = $this->programme();
        $twoLevels = $programme !== null && $programme->levels->count() >= 2;
        $dob = $this->input('dob');
        $age = is_string($dob) ? DateOfBirth::age($dob) : null;
        $guardian = $age !== null && $age < 18 ? 'required' : 'nullable';

        return [
            ...$rules,
            'name' => ['required', 'string', 'max:255', new FullName],
            'starting_point' => [$twoLevels ? 'required' : 'nullable', 'string', Rule::in($this->labels(LookupGroup::StartingPoints))],
            'gender' => ['required', 'string', Rule::in($this->labels(LookupGroup::Genders))],
            'dob' => ['required', 'string', new DateOfBirth],
            'guardian_name' => [$guardian, 'string', 'max:255', new FullName],
            'guardian_phone' => [$guardian, 'string', new NigerianPhone],
            'phone' => ['required', 'string', new NigerianPhone],
            'whatsapp' => ['nullable', 'string', new NigerianPhone],
            'state' => ['required', 'string', Rule::in($this->labels(LookupGroup::States))],
            'address' => ['required', 'string', 'min:3', 'max:500'],
            'education_level' => ['required', 'string', Rule::in($this->labels(LookupGroup::EducationLevels))],
            'current_status' => ['required', 'string', Rule::in($this->labels(LookupGroup::CurrentStatuses))],
            'heard_about' => ['nullable', 'string', Rule::in($this->labels(LookupGroup::HeardAboutOptions))],
            'environment' => ['required', 'string', Rule::in([TrainingEnvironment::InPerson->value])],
            'consent' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => "The student's account needs a first and last name.",
            'consent.required' => 'Confirm that the student has given consent.',
            'consent.accepted' => 'Confirm that the student has given consent.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('programme_id') && $this->programme() === null) {
                    $validator->errors()->add('programme_id', 'Only a published programme can be assigned.');
                }
            },
        ];
    }

    private function programme(): ?Programme
    {
        $id = $this->input('programme_id');

        return is_string($id) && $id !== '' ? Programme::query()->published()->with('levels')->find($id) : null;
    }

    private function student(): User
    {
        /** @var User $student */
        $student = $this->route('student');

        return $student;
    }

    private function allocatesPaidStudent(): bool
    {
        $programmeId = $this->input('programme_id');

        if (! is_string($programmeId) || ! $this->filled('cohort_id')) {
            return false;
        }

        return app(StudentApplications::class)->liveFor($this->student(), $programmeId)?->status === ApplicationStatus::Paid;
    }

    /**
     * @return array<string, mixed>
     */
    private function detailsOf(Application $application): array
    {
        return [
            ...$application->only(self::REUSABLE),
            'dob' => $application->dob?->toDateString(),
            'environment' => $application->environment->value,
            'starting_point' => $application->starting_point->value,
        ];
    }

    /**
     * @return list<string>
     */
    private function labels(LookupGroup $group): array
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
