<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Student\Scholarship\SubmitAptitudeAttempt;
use App\Enums\QuizAttemptStatus;
use App\Models\AptitudeAttempt;
use Illuminate\Console\Command;

/**
 * Grades aptitude test attempts whose time has run out, from the answers saved in time, so an applicant who closed the
 * tab still gets a result. Safe to run twice and alongside a submit: each attempt is graded once, under its row lock.
 */
class SubmitExpiredAptitudeAttemptsCommand extends Command
{
    protected $signature = 'scholarship-tests:submit-expired';

    protected $description = 'Grade scholarship aptitude test attempts whose time has run out';

    public function handle(SubmitAptitudeAttempt $submit): int
    {
        $graded = 0;

        AptitudeAttempt::query()
            ->where('status', QuizAttemptStatus::InProgress->value)
            ->where('expires_at', '<=', now())
            ->select(['id'])
            ->chunkById(100, function ($attempts) use ($submit, &$graded): void {
                foreach ($attempts as $attempt) {
                    if ($submit->auto($attempt->id)) {
                        $graded++;
                    }
                }
            });

        $this->info("Graded {$graded} expired attempt(s).");

        return self::SUCCESS;
    }
}
