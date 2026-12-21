<?php

declare(strict_types=1);

namespace App\Actions\Student\Streak;

use App\Models\StudentStreak;

/**
 * A learner's streak as it stands now. It is worked out from the last counted day, so a lapsed streak reads 0 even if the
 * nightly reset has not run yet. A streak survives until the end of the day after the last action, so the learner still
 * has "today" to continue it.
 */
final class StreakStatus
{
    /**
     * @return array{current: int, longest: int, last_activity_date: string|null, active_today: bool}
     */
    public function handle(?StudentStreak $streak): array
    {
        if (! $streak instanceof StudentStreak) {
            return ['current' => 0, 'longest' => 0, 'last_activity_date' => null, 'active_today' => false];
        }

        $last = $streak->last_activity_date?->toDateString();
        $today = LearningDay::today();
        $alive = $last !== null && $last >= LearningDay::before($today);

        return [
            'current' => $alive ? $streak->current_streak : 0,
            'longest' => $streak->longest_streak,
            'last_activity_date' => $last,
            'active_today' => $last === $today,
        ];
    }
}
