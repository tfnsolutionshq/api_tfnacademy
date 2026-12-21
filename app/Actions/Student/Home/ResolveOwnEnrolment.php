<?php

declare(strict_types=1);

namespace App\Actions\Student\Home;

use App\Actions\Student\Shared\OwnRecords;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Picks the enrolment a cohort screen is about. Cohort data may be read with an `active` or `completed` enrolment in
 * that cohort; anything else (someone else's cohort, an unpaid place, a withdrawn one) is a plain 404.
 */
final class ResolveOwnEnrolment
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * @throws ModelNotFoundException<Enrolment>
     */
    public function forCohort(User $student, string $cohortId): Enrolment
    {
        return $this->own->enrolments($student)
            ->where('cohort_id', $cohortId)
            ->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
            ->with(['cohort', 'programme', 'application'])
            ->orderByDesc('activated_at')
            ->firstOrFail();
    }

    /**
     * The enrolment a cohort screen is about: the named cohort (404 if it is not the caller's to read), or the default.
     *
     * @throws ModelNotFoundException<Enrolment>
     */
    public function forRequest(User $student, ?string $cohortId): ?Enrolment
    {
        return $cohortId !== null ? $this->forCohort($student, $cohortId) : $this->default($student);
    }

    public function default(User $student): ?Enrolment
    {
        return $this->defaultFrom(
            $this->own->enrolments($student)->with(['cohort', 'programme', 'application'])->get(),
        );
    }

    /**
     * The default when no cohort is named: the most recently activated active enrolment, else the latest completed one.
     * Works on an already loaded list so the caller needs no extra query.
     *
     * @param  Collection<int, Enrolment>  $enrolments
     */
    public function defaultFrom(Collection $enrolments): ?Enrolment
    {
        foreach ([EnrolmentStatus::Active, EnrolmentStatus::Completed] as $status) {
            $match = $enrolments
                ->filter(static fn (Enrolment $enrolment): bool => $enrolment->status === $status && $enrolment->cohort_id !== null)
                ->sortByDesc(static fn (Enrolment $enrolment): string => ($enrolment->activated_at?->format('Y-m-d H:i:s.u') ?? '').'|'.$enrolment->id)
                ->first();

            if ($match instanceof Enrolment) {
                return $match;
            }
        }

        return null;
    }
}
