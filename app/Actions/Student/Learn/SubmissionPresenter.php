<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Enums\EnrolmentStatus;
use App\Enums\SubmissionStatus;
use App\Models\AssignmentSubmission;
use App\Models\Enrolment;
use App\Models\ModuleItem;

/**
 * The learner's view of a submission. Score, feedback and the grading time exist only once it has been graded: before
 * that they are null, whatever staff may have started typing. Who graded it is never shown.
 */
final class SubmissionPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function handle(AssignmentSubmission $submission, ModuleItem $item, Enrolment $enrolment): array
    {
        $graded = $submission->status === SubmissionStatus::Graded;

        return [
            'id' => $submission->id,
            'status' => $submission->status->value,
            'notes' => $submission->notes,
            'link' => $submission->link,
            'is_late' => $submission->is_late,
            'submitted_at' => $submission->submitted_at->toIso8601String(),
            'score' => $graded ? $submission->score : null,
            'max_score' => $item->max_score,
            'feedback' => $graded ? $submission->feedback : null,
            'graded_at' => $graded ? $submission->graded_at?->toIso8601String() : null,
            'can_edit' => ! $graded && $enrolment->status === EnrolmentStatus::Active,
        ];
    }
}
