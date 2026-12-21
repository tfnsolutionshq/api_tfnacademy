<?php

declare(strict_types=1);

namespace App\Actions\Student\Streak;

use App\Models\StudentStreak;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Notes that a learner did something that counts as learning on the day of `$at` (Lagos time).
 *
 * The first action of a day extends the streak when the previous day also had one, and otherwise starts it again at 1;
 * more actions on the same day, or an action dated before the last counted day, change nothing. The learner's own (always
 * existing) account row is locked so two simultaneous actions are handled one at a time; the streak row may not exist
 * yet, and locking a missing row would take a gap lock in MySQL.
 */
final class RecordLearningActivity
{
    public function handle(string $userId, CarbonInterface $at): void
    {
        $day = LearningDay::of($at);

        DB::transaction(function () use ($userId, $day): void {
            if (User::query()->whereKey($userId)->lockForUpdate()->value('id') === null) {
                return;
            }

            $streak = StudentStreak::query()->where('user_id', $userId)->first();

            if ($streak === null) {
                StudentStreak::query()->create([
                    'user_id' => $userId,
                    'current_streak' => 1,
                    'longest_streak' => 1,
                    'last_activity_date' => $day,
                ]);

                return;
            }

            $last = $streak->last_activity_date?->toDateString();

            if ($last !== null && $day <= $last) {
                return;
            }

            $current = $last !== null && $last === LearningDay::before($day) ? $streak->current_streak + 1 : 1;

            $streak->update([
                'current_streak' => $current,
                'longest_streak' => max($current, $streak->longest_streak),
                'last_activity_date' => $day,
                'reached_seven_on' => $streak->reached_seven_on ?? ($current >= 7 ? $day : null),
            ]);
        });
    }
}
