<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Queued in-app notice to a student that an assignment has been graded. It carries no score or feedback: those are read
 * through the student endpoints, which only reveal them once graded.
 */
final class AssignmentGradedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $itemId,
        public readonly string $itemTitle,
        public readonly string $submissionId,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Assignment graded',
            'body' => "Your work on \"{$this->itemTitle}\" has been graded.",
            'item_id' => $this->itemId,
            'submission_id' => $this->submissionId,
        ];
    }
}
