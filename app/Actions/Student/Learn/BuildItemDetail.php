<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Actions\Student\Quiz\QuizSummary;
use App\Actions\Student\Schedule\SessionLinkWindow;
use App\Enums\EnrolmentStatus;
use App\Enums\ItemType;
use App\Exceptions\ItemLockedException;
use App\Models\AssignmentSubmission;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\User;

/**
 * One item with what is needed to open it. Video and document files come as signed links; nothing here is a path.
 */
final class BuildItemDetail
{
    public function __construct(
        private readonly UnlockRule $unlock,
        private readonly CompletedItems $completed,
        private readonly LearnFileUrl $fileUrl,
        private readonly SubmissionPresenter $submission,
        private readonly QuizSummary $quiz,
        private readonly SessionLinkWindow $linkWindow,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ItemLockedException
     */
    public function handle(User $student, Enrolment $enrolment, ModuleItem $item): array
    {
        $state = $this->unlock->state($item->module, $enrolment);

        if ($state['locked']) {
            throw new ItemLockedException($state['opens_at']);
        }

        $done = $this->completed->handle($enrolment, collect([$item]));

        $detail = [
            'id' => $item->id,
            'type' => $item->type->value,
            'title' => $item->title,
            'duration_minutes' => $item->duration_minutes,
            'completed' => isset($done[$item->id]),
            'locked' => false,
            'can_complete' => $enrolment->status === EnrolmentStatus::Active && $item->type->selfCompletable(),
            'module' => ['id' => $item->module->id, 'name' => $item->module->name],
            'content' => null,
            'assignment' => null,
            'quiz' => null,
            'session' => null,
        ];

        if ($item->type === ItemType::Video || $item->type === ItemType::Document) {
            $detail['content'] = $this->content($student, $enrolment, $item);
        }

        if ($item->type === ItemType::Assignment) {
            $submission = AssignmentSubmission::query()
                ->where('enrolment_id', $enrolment->id)
                ->where('module_item_id', $item->id)
                ->first();

            $detail['assignment'] = [
                'instructions' => $item->instructions,
                'due_at' => $item->due_at?->toIso8601String(),
                'max_score' => $item->max_score,
                'can_submit' => $enrolment->status === EnrolmentStatus::Active && ($submission === null || $submission->status->value === 'submitted'),
                'submission' => $submission === null ? null : $this->submission->handle($submission, $item, $enrolment),
            ];
        }

        if ($item->type === ItemType::Quiz) {
            $detail['quiz'] = $this->quiz->handle($enrolment, $item);
        }

        // A live class shows its session only when that session belongs to the learner's own cohort.
        $session = $item->classSession;

        if ($item->type === ItemType::LiveClass && $session !== null && $session->cohort_id === $enrolment->cohort_id) {
            $detail['session'] = [
                'title' => $session->title,
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'mode' => $session->mode->value,
                'location' => $session->location,
                'link' => $this->linkWindow->link($session),
                'link_visible_from' => $this->linkWindow->visibleFrom($session)?->utc()->toIso8601String(),
            ];
        }

        return $detail;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function content(User $student, Enrolment $enrolment, ModuleItem $item): ?array
    {
        $asset = $item->mediaAsset;

        if ($asset !== null) {
            $expires = $this->fileUrl->expiry();

            return [
                'kind' => 'file',
                'url' => $this->fileUrl->for($item, $enrolment, $student, $expires),
                'expires_at' => $expires->toIso8601String(),
                'mime_type' => $asset->mime_type,
            ];
        }

        if ($item->external_url !== null && $item->external_url !== '') {
            return ['kind' => 'external', 'url' => $item->external_url, 'expires_at' => null, 'mime_type' => null];
        }

        return null;
    }
}
