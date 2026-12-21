<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\NotificationChannel;
use App\Enums\SubmissionStatus;
use App\Models\AssignmentSubmission;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\AssignmentGradedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grades a submission (Submitted -> Graded). Staff may correct a grade later; the learner is told each time. The
 * learner's in-app switch is respected. Score may not exceed the assignment's highest score.
 */
final class GradeSubmission
{
    public function __construct(private readonly AdminAudit $audit) {}

    public function handle(User $actor, AssignmentSubmission $submission, int $score, ?string $feedback): AssignmentSubmission
    {
        return DB::transaction(function () use ($actor, $submission, $score, $feedback): AssignmentSubmission {
            $locked = AssignmentSubmission::query()->whereKey($submission->getKey())->lockForUpdate()->with(['item', 'enrolment'])->firstOrFail();
            $max = $locked->item->max_score ?? 100;

            if ($score < 0 || $score > $max) {
                throw ValidationException::withMessages(['score' => ["The score must be between 0 and {$max}."]]);
            }

            $feedback = $feedback !== null && trim($feedback) !== '' ? trim($feedback) : null;
            $regrade = $locked->status === SubmissionStatus::Graded;

            $locked->update([
                'status' => SubmissionStatus::Graded,
                'score' => $score,
                'feedback' => $feedback,
                'graded_by' => $actor->getKey(),
                'graded_at' => now(),
            ]);

            $this->audit->record(
                actor: $actor,
                action: 'assignment.graded',
                target: $locked,
                metadata: ['item_id' => $locked->module_item_id, 'score' => $score, 'max_score' => $max, 'regrade' => $regrade],
                text: ($regrade ? 'Re-graded' : 'Graded')." a submission for \"{$locked->item->title}\"",
            );

            $student = $locked->enrolment->user_id === null ? null : User::query()->find($locked->enrolment->user_id);

            if ($student instanceof User && StudentProfile::forUser($student)->allows(NotificationChannel::InApp)) {
                $student->notify(new AssignmentGradedNotification($locked->item->id, $locked->item->title, $locked->id));
            }

            return $locked;
        });
    }
}
