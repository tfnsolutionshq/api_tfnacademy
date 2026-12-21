<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ClassroomPostType;
use App\Jobs\NotifyCohortLearners;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Notifications\StudentNoticeNotification;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Tells a cohort's active learners (in-app only) when staff post an announcement or schedule, change or cancel a
 * session, without touching the admin actions that do those things. It runs after the write has committed and never
 * lets a failure undo or fail the staff member's own action.
 *
 *  - a staff announcement in the classroom;
 *  - a session scheduled (creating one that has already ended, for example to record attendance, sends nothing);
 *  - a session whose time, mode or place changed (only while it has not ended);
 *  - a session deleted before it ended (that is how a class is cancelled).
 */
final class StudentNoticeObserver
{
    public bool $afterCommit = true;

    public function created(Model $model): void
    {
        $this->safely(function () use ($model): void {
            if ($model instanceof ClassroomPost && $this->isAnnouncement($model)) {
                $this->send($model->cohort_id, StudentNoticeNotification::ANNOUNCEMENT, 'announcement', 'New announcement', 'A new announcement was posted in your classroom.', ['kind' => 'classroom_post', 'id' => $model->id]);
            } elseif ($model instanceof ClassSession && $model->ends_at->isFuture()) {
                $this->send($model->cohort_id, StudentNoticeNotification::SESSION_SCHEDULED, 'session', 'Class scheduled', "\"{$model->title}\" is scheduled for {$this->when($model)}.", ['kind' => 'session', 'id' => $model->id]);
            }
        });
    }

    public function updated(Model $model): void
    {
        $this->safely(function () use ($model): void {
            if ($model instanceof ClassSession && $model->ends_at->isFuture() && $model->wasChanged(['starts_at', 'ends_at', 'mode', 'location'])) {
                $this->send($model->cohort_id, StudentNoticeNotification::SESSION_CHANGED, 'session', 'Class updated', "\"{$model->title}\" is now {$this->when($model)}.", ['kind' => 'session', 'id' => $model->id]);
            }
        });
    }

    public function deleted(Model $model): void
    {
        $this->safely(function () use ($model): void {
            if ($model instanceof ClassSession && $model->ends_at->isFuture()) {
                $this->send($model->cohort_id, StudentNoticeNotification::SESSION_CANCELLED, 'session', 'Class cancelled', "\"{$model->title}\" on {$this->when($model)} has been cancelled.", null);
            }
        });
    }

    private function isAnnouncement(ClassroomPost $post): bool
    {
        return $post->posted_as_admin && $post->parent_id === null && $post->type === ClassroomPostType::Announcement;
    }

    private function when(ClassSession $session): string
    {
        return $session->starts_at->copy()->timezone((string) config('tfn.display_timezone', 'Africa/Lagos'))->format('D j M Y, g:ia');
    }

    /**
     * @param  array{kind: string, id: string}|null  $link
     */
    private function send(string $cohortId, string $type, string $category, string $title, string $body, ?array $link): void
    {
        if (Cohort::query()->whereKey($cohortId)->doesntExist()) {
            return;
        }

        NotifyCohortLearners::dispatch($cohortId, $type, $category, $title, $body, $link);
    }

    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
