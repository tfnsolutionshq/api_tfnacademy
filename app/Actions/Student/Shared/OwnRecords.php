<?php

declare(strict_types=1);

namespace App\Actions\Student\Shared;

use App\Actions\Students\LinkStudentEnrolments;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one place that decides which records belong to a student.
 */
final class OwnRecords
{
    /**
     * Enrolments held by the student's account.
     *
     * @return Builder<Enrolment>
     */
    public function enrolments(User $student): Builder
    {
        return Enrolment::query()->where('user_id', $student->id);
    }

    /**
     * Payments of the student's own applications.
     *
     * @return Builder<Payment>
     */
    public function payments(User $student): Builder
    {
        return Payment::query()->whereIn('application_id', $this->applications($student)->select('id'));
    }

    /**
     * Linked through an enrolment, or sharing the account's email (unpaid applications have no enrolment).
     *
     * @return Builder<Application>
     */
    public function applications(User $student): Builder
    {
        return Application::query()->where(static function (Builder $own) use ($student): void {
            $own->whereIn('id', Enrolment::query()->where('user_id', $student->id)->select('application_id'))
                ->orWhereRaw('LOWER(email) = ?', [LinkStudentEnrolments::normalise($student->email)]);
        });
    }
}
