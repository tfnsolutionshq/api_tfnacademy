<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Actions\Student\Shared\OwnRecords;
use App\Enums\EnrolmentStatus;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Which sessions belong to a learner: those of the cohorts they hold an `active` or `completed` enrolment in (read-only
 * once completed). Never resolved from an id alone; anything else is the same 404 as a missing record.
 */
final class OwnSchedule
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * The learner's enrolments with a cohort, keyed by cohort id (an active one wins over a completed one).
     *
     * @return Collection<string, Enrolment>
     */
    public function enrolments(User $student): Collection
    {
        /** @var Collection<string, Enrolment> $enrolments */
        $enrolments = $this->own->enrolments($student)
            ->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
            ->whereNotNull('cohort_id')
            ->with('cohort.programme')
            ->get()
            ->sortBy(static fn (Enrolment $enrolment): int => $enrolment->status === EnrolmentStatus::Active ? 1 : 0)
            ->keyBy('cohort_id');

        return $enrolments;
    }

    /**
     * @param  Collection<string, Enrolment>  $enrolments
     * @return Builder<ClassSession>
     */
    public function sessions(Collection $enrolments): Builder
    {
        return ClassSession::query()
            ->whereIn('cohort_id', $enrolments->keys()->all())
            ->with('cohort.programme');
    }

    /**
     * @param  Collection<string, Enrolment>  $enrolments
     *
     * @throws ModelNotFoundException<ClassSession>
     */
    public function find(Collection $enrolments, string $sessionId): ClassSession
    {
        return $this->sessions($enrolments)->whereKey($sessionId)->firstOrFail();
    }
}
