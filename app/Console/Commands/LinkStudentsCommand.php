<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Admin\Admissions\CreateStudentUser;
use App\Actions\Students\LinkStudentEnrolments;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Links existing enrolments to student accounts by email. Safe to re-run.
 */
class LinkStudentsCommand extends Command
{
    protected $signature = 'students:link
        {--dry-run : Report what would change without writing or emailing}
        {--create-accounts : Also create missing accounts for paid, active and completed learners. THIS EMAILS THEM.}';

    protected $description = 'Link enrolments to student accounts by email';

    public function handle(LinkStudentEnrolments $link, CreateStudentUser $createStudentUser): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $create = (bool) $this->option('create-accounts');
        $linked = 0;
        $accounts = 0;
        $missing = 0;

        $unlinked = Enrolment::query()->whereNull('user_id')->with('application.programme')->get()
            ->filter(static fn (Enrolment $enrolment): bool => $enrolment->application !== null)
            ->groupBy(static fn (Enrolment $enrolment): string => LinkStudentEnrolments::normalise((string) $enrolment->application?->email));

        foreach ($unlinked as $email => $enrolments) {
            $student = User::query()->students()->whereRaw('LOWER(email) = ?', [(string) $email])->first();

            if ($student !== null) {
                $linked += $enrolments->count();

                if (! $dryRun) {
                    $link->handle($student);
                }

                continue;
            }

            $application = $enrolments->first(static fn (Enrolment $enrolment): bool => in_array(
                $enrolment->status,
                [EnrolmentStatus::Paid, EnrolmentStatus::Active, EnrolmentStatus::Completed],
                true,
            ))?->application;

            if ($application === null) {
                continue;
            }

            if (! $create) {
                $missing++;

                continue;
            }

            if ($dryRun || $createStudentUser->handle($application) !== null) {
                $accounts++;
                $linked += $enrolments->count();
            }
        }

        $this->info(sprintf(
            '%s%d enrolment(s) linked, %d account(s) created or given student access.',
            $dryRun ? '[dry run] ' : '',
            $linked,
            $accounts,
        ));

        if ($missing > 0) {
            $this->warn("{$missing} paid learner(s) have no student account. Re-run with --create-accounts to create them (they will be emailed).");
        }

        return self::SUCCESS;
    }
}
