<?php

declare(strict_types=1);

namespace App\Actions\Students;

use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * One email is one student account with any number of enrolments. Attaches the not-yet-linked
 * enrolments whose application used this account's email (compared without case). Idempotent.
 */
final class LinkStudentEnrolments
{
    public function handle(User $student): int
    {
        $enrolments = Enrolment::query()
            ->whereNull('user_id')
            ->whereHas('application', static fn (Builder $application): Builder => $application
                ->whereRaw('LOWER(email) = ?', [self::normalise($student->email)]))
            ->get();

        foreach ($enrolments as $enrolment) {
            $enrolment->update(['user_id' => $student->getKey()]);
        }

        return $enrolments->count();
    }

    public static function normalise(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
