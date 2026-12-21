<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Student\Streak\LearningDay;
use App\Models\StudentStreak;
use Illuminate\Console\Command;

/**
 * Sets the stored current streak to 0 for learners who missed a whole day (Lagos time). Reading a streak already treats
 * such a streak as 0, so this only keeps the stored figure honest. Safe to run at any time and any number of times.
 */
class ResetLapsedStreaksCommand extends Command
{
    protected $signature = 'streaks:reset-lapsed';

    protected $description = 'Reset the current streak of learners who missed a day';

    public function handle(): int
    {
        $cutoff = LearningDay::before(LearningDay::today());

        $reset = StudentStreak::query()
            ->where('current_streak', '>', 0)
            ->where('last_activity_date', '<', $cutoff)
            ->update(['current_streak' => 0]);

        $this->info("Reset {$reset} lapsed streak(s).");

        return self::SUCCESS;
    }
}
