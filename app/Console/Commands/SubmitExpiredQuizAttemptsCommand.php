<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Student\Quiz\SubmitQuizAttempt;
use App\Enums\QuizAttemptStatus;
use App\Models\QuizAttempt;
use Illuminate\Console\Command;

/**
 * Grades quiz attempts whose time has run out, from the answers saved in time. Runs every minute, so a learner who
 * closed the tab still gets a result, a pass and credit without having to come back. Safe to run twice and alongside a
 * learner's own submit: each attempt is graded once, under its row lock.
 */
class SubmitExpiredQuizAttemptsCommand extends Command
{
    protected $signature = 'quizzes:submit-expired';

    protected $description = 'Grade quiz attempts whose time has run out';

    public function handle(SubmitQuizAttempt $submit): int
    {
        $graded = 0;

        QuizAttempt::query()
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
