<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\StudentNoticeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends one in-app notice to every learner who is currently active in a cohort. Learners who switched in-app messages
 * off, whose account is closed or who are not active in the cohort get nothing. Carries ids and fixed wording only.
 */
final class NotifyCohortLearners implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    /**
     * @param  array{kind: string, id: string}|null  $link
     */
    public function __construct(
        private readonly string $cohortId,
        private readonly string $type,
        private readonly string $category,
        private readonly string $title,
        private readonly string $body,
        private readonly ?array $link = null,
    ) {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $userIds = Enrolment::query()
            ->where('cohort_id', $this->cohortId)
            ->where('status', EnrolmentStatus::Active->value)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        User::query()
            ->whereIn('id', $userIds)
            ->where('is_active', true)
            ->chunkById(100, function ($users): void {
                $optedOut = StudentProfile::query()
                    ->whereIn('user_id', $users->modelKeys())
                    ->where('notify_in_app', false)
                    ->pluck('user_id')
                    ->all();

                foreach ($users as $user) {
                    if (in_array($user->getKey(), $optedOut, true)) {
                        continue;
                    }

                    $user->notify(new StudentNoticeNotification($this->type, $this->category, $this->title, $this->body, $this->link));
                }
            });
    }
}
