<?php

declare(strict_types=1);

namespace App\Actions\Admin\Students;

use App\Actions\Students\LinkStudentEnrolments;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The applications behind a student: those linked through an enrolment, plus any made with their email.
 */
final class StudentApplications
{
    /**
     * @return Builder<Application>
     */
    public function query(User $student): Builder
    {
        $email = LinkStudentEnrolments::normalise($student->email);

        return Application::query()->where(static fn (Builder $query) => $query
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orWhereIn('id', Enrolment::query()->where('user_id', $student->getKey())->select('application_id')));
    }

    /**
     * The application, if any, that already occupies this programme for the student.
     */
    public function liveFor(User $student, string $programmeId): ?Application
    {
        return $this->query($student)
            ->where('programme_id', $programmeId)
            ->whereNotIn('status', [
                ApplicationStatus::Draft->value,
                ApplicationStatus::Rejected->value,
                ApplicationStatus::Withdrawn->value,
                ApplicationStatus::Declined->value,
                ApplicationStatus::Expired->value,
            ])
            ->whereNotIn('id', Enrolment::query()
                ->whereIn('status', [EnrolmentStatus::Completed->value, EnrolmentStatus::Withdrawn->value])
                ->select('application_id'))
            ->latest()
            ->first();
    }
}
