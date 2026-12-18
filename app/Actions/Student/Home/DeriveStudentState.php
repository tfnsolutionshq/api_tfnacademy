<?php

declare(strict_types=1);

namespace App\Actions\Student\Home;

use App\Actions\Student\Shared\OwnRecords;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\StudentHomeState;
use App\Enums\StudentStatus;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\User;

/**
 * The single state the student front end switches on, plus what it needs to draw it.
 *
 * Enrolment states reuse {@see StudentStatus::derive()}, the same precedence staff see. An unpaid application with no
 * enrolment (no seat held) also counts as waiting for payment, because that is what the person experiences.
 */
final class DeriveStudentState
{
    /** Applications that are still going somewhere. Everything else (rejected, expired, paid, ...) is not "waiting". */
    private const OPEN_APPLICATION = [
        ApplicationStatus::Submitted,
        ApplicationStatus::UnderReview,
        ApplicationStatus::AwaitingPayment,
        ApplicationStatus::AssessmentPending,
        ApplicationStatus::Assessed,
        ApplicationStatus::Awarded,
    ];

    public function __construct(
        private readonly OwnRecords $own,
        private readonly ResolveOwnEnrolment $resolve,
        private readonly SupportContact $support,
    ) {}

    /**
     * @return array{
     *     state: StudentHomeState,
     *     enrolments: list<array<string, mixed>>,
     *     waiting: array<string, mixed>|null,
     * }
     */
    public function handle(User $student): array
    {
        if ($student->must_change_password) {
            return ['state' => StudentHomeState::PasswordChangeRequired, 'enrolments' => [], 'waiting' => null];
        }

        $enrolments = $this->own->enrolments($student)
            ->where('status', '!=', EnrolmentStatus::Withdrawn->value)
            ->with(['programme', 'cohort', 'application'])
            ->get();

        $status = StudentStatus::derive(true, $enrolments->map(static fn (Enrolment $enrolment): EnrolmentStatus => $enrolment->status));
        $application = null;

        // Nothing live, or only finished work: an open application still means this person is waiting to pay.
        if (in_array($status, [StudentStatus::None, StudentStatus::Completed], true)) {
            $application = $this->own->applications($student)
                ->whereIn('status', array_map(static fn (ApplicationStatus $s): string => $s->value, self::OPEN_APPLICATION))
                ->with('programme')
                ->latest('created_at')
                ->first();

            if ($application instanceof Application) {
                $status = StudentStatus::AwaitingPayment;
            }
        }

        $state = match ($status) {
            StudentStatus::Active => StudentHomeState::Active,
            StudentStatus::AwaitingAllocation => StudentHomeState::AwaitingAllocation,
            StudentStatus::AwaitingPayment => StudentHomeState::AwaitingPayment,
            StudentStatus::Completed => StudentHomeState::Completed,
            default => StudentHomeState::None,
        };

        $current = $this->resolve->defaultFrom($enrolments);

        return [
            'state' => $state,
            'enrolments' => $enrolments
                ->map(static fn (Enrolment $enrolment): array => [
                    'id' => $enrolment->id,
                    'status' => $enrolment->status->value,
                    'is_current' => $current instanceof Enrolment && $current->id === $enrolment->id,
                    'application_reference' => $enrolment->application?->reference,
                    'programme' => self::programme($enrolment->programme),
                    'cohort' => $enrolment->cohort === null ? null : [
                        'id' => $enrolment->cohort->id,
                        'name' => $enrolment->cohort->name,
                        'status' => $enrolment->cohort->status->value,
                        'start_date' => $enrolment->cohort->start_date?->toDateString(),
                        'end_date' => $enrolment->cohort->end_date?->toDateString(),
                    ],
                ])
                ->sortBy([['is_current', 'desc'], ['status', 'asc'], ['id', 'asc']])
                ->values()
                ->all(),
            'waiting' => $this->waiting($state, $enrolments->all(), $application),
        ];
    }

    /**
     * @param  list<Enrolment>  $enrolments
     * @return array<string, mixed>|null
     */
    private function waiting(StudentHomeState $state, array $enrolments, ?Application $application): ?array
    {
        $wanted = match ($state) {
            StudentHomeState::AwaitingAllocation => EnrolmentStatus::Paid,
            StudentHomeState::AwaitingPayment => EnrolmentStatus::AwaitingPayment,
            default => null,
        };

        if ($wanted === null) {
            return null;
        }

        $enrolment = collect($enrolments)->first(static fn (Enrolment $candidate): bool => $candidate->status === $wanted);

        $programme = $enrolment instanceof Enrolment ? $enrolment->programme : $application?->programme;
        $reference = $enrolment instanceof Enrolment ? $enrolment->application?->reference : $application?->reference;

        if (! $programme instanceof Programme) {
            return null;
        }

        return [
            'application_reference' => $reference,
            'programme' => self::programme($programme),
            'tools_text' => filled($programme->tools_text) ? $programme->tools_text : null,
            'requirements' => filled($programme->need_to_know) ? $programme->need_to_know : null,
            'support' => $this->support->handle(),
        ];
    }

    /**
     * @return array{id: string, name: string, slug: string}
     */
    private static function programme(Programme $programme): array
    {
        return ['id' => $programme->id, 'name' => $programme->name, 'slug' => $programme->slug];
    }
}
