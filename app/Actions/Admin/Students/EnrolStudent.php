<?php

declare(strict_types=1);

namespace App\Actions\Admin\Students;

use App\Actions\Admin\Admissions\AllocateToCohort;
use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Payments\ReserveSeat;
use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\CohortStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\StartingPoint;
use App\Enums\TrainingEnvironment;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Setting;
use App\Models\User;
use App\Rules\NigerianPhone;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Assigns a student to a programme and, optionally, a cohort.
 *
 * - Already paid and waiting for a cohort: allocated through the normal allocation action.
 * - Otherwise: a new application awaiting payment, holding a seat when a cohort is given. No money moves here.
 */
final class EnrolStudent
{
    public function __construct(
        private readonly StudentApplications $applications,
        private readonly AllocateToCohort $allocate,
        private readonly ReserveSeat $reserveSeat,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $details  validated applicant details (unused when allocating a paid student)
     */
    public function handle(User $actor, User $student, Programme $programme, ?Cohort $cohort, array $details): Enrolment
    {
        if (! $student->is_active) {
            throw new ConflictHttpException('This account is deactivated. Activate it first.');
        }

        if ($cohort !== null && $cohort->programme_id !== $programme->id) {
            throw new UnprocessableEntityHttpException('The cohort does not belong to this programme.');
        }

        $live = $this->applications->liveFor($student, $programme->id);

        if ($live !== null && $cohort !== null && $live->status === ApplicationStatus::Paid) {
            $this->allocate->handle($actor, $live, $cohort);

            return $this->enrolmentFor($live, $student);
        }

        if ($live !== null) {
            throw new ConflictHttpException("This student already has an application for this programme ({$live->reference}, {$live->status->value}).");
        }

        if ($cohort !== null && $cohort->status !== CohortStatus::Open) {
            throw new ConflictHttpException('The cohort is not open for enrolment.');
        }

        return DB::transaction(function () use ($actor, $student, $programme, $cohort, $details): Enrolment {
            // Serialises double submissions for the same student.
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            if ($this->applications->liveFor($student, $programme->id) !== null) {
                throw new ConflictHttpException('This student already has an application for this programme.');
            }

            $application = $this->createApplication($student, $programme, $cohort, $details);

            if ($cohort !== null) {
                $minutes = (int) (Setting::query()->where('key', 'payment.window_minutes')->value('value')
                    ?? config('tfn.payment_window_minutes', 30));

                $this->reserveSeat->handle($cohort, $application, null, CarbonImmutable::now('UTC')->addMinutes($minutes));
            }

            $enrolment = Enrolment::query()->updateOrCreate(
                ['application_id' => $application->id],
                [
                    'user_id' => $student->id,
                    'programme_id' => $programme->id,
                    'cohort_id' => $cohort?->id,
                    'status' => EnrolmentStatus::AwaitingPayment,
                ],
            );

            $this->audit->record(
                actor: $actor,
                action: 'student.enrolled',
                target: $enrolment,
                metadata: ['application_id' => $application->id, 'programme_id' => $programme->id, 'cohort_id' => $cohort?->id],
                text: "Assigned {$student->name} to {$programme->name}",
            );

            return $enrolment;
        });
    }

    private function enrolmentFor(Application $application, User $student): Enrolment
    {
        $enrolment = Enrolment::query()->where('application_id', $application->id)->firstOrFail();

        if ($enrolment->user_id === null) {
            $enrolment->update(['user_id' => $student->id]);
        }

        return $enrolment;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function createApplication(User $student, Programme $programme, ?Cohort $cohort, array $details): Application
    {
        $text = static fn (string $key): ?string => isset($details[$key]) && trim((string) $details[$key]) !== ''
            ? trim((string) $details[$key])
            : null;

        $phone = NigerianPhone::normalize((string) $text('phone'));
        $whatsapp = $text('whatsapp');
        $guardianPhone = $text('guardian_phone');
        $now = CarbonImmutable::now('UTC');

        return Application::query()->create([
            'reference' => ReferenceGenerator::generate(
                'TFN',
                static fn (string $candidate): bool => Application::withTrashed()->where('reference', $candidate)->exists(),
            ),
            'type' => ApplicationType::Paid,
            'status' => ApplicationStatus::AwaitingPayment,
            'programme_id' => $programme->id,
            'cohort_id' => $cohort?->id,
            'starting_point' => StartingPoint::from($text('starting_point') ?? StartingPoint::Beginner->value),
            'name' => $student->name,
            'gender' => $text('gender'),
            'dob' => $text('dob'),
            'guardian_name' => $text('guardian_name'),
            'guardian_phone' => $guardianPhone !== null ? NigerianPhone::normalize($guardianPhone) : null,
            'email' => mb_strtolower($student->email),
            'phone' => $phone,
            'whatsapp' => $whatsapp !== null ? NigerianPhone::normalize($whatsapp) : $phone,
            'state' => $text('state'),
            'address' => $text('address'),
            'education_level' => $text('education_level'),
            'current_status' => $text('current_status'),
            'heard_about' => $text('heard_about'),
            'environment' => TrainingEnvironment::from((string) $text('environment')),
            'consent_at' => $now,
            'consent_version' => Application::CONSENT_ADMIN_RECORDED,
            'status_token_hash' => Application::hashStatusToken(Str::random(40)),
            'submitted_at' => $now,
        ]);
    }
}
