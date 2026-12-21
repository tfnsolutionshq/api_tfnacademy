<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Enums\ItemType;
use App\Models\AssignmentSubmission;
use App\Models\Enrolment;
use App\Models\ItemCompletion;
use App\Models\ModuleItem;
use App\Models\QuizAttempt;
use App\Models\SessionAttendance;
use Illuminate\Support\Collection;

/**
 * Which items a learner has finished. Four kinds of evidence, four queries however many items there are:
 * a tick on a video or document, a submission for an assignment, "present" at the session of a live class, and a
 * passed attempt for a quiz (failed or unfinished attempts do not count).
 */
final class CompletedItems
{
    /**
     * @param  Collection<int, ModuleItem>  $items
     * @return array<string, true> item id => true
     */
    public function handle(Enrolment $enrolment, Collection $items): array
    {
        if ($items->isEmpty()) {
            return [];
        }

        $done = [];

        $ticked = ItemCompletion::query()
            ->where('enrolment_id', $enrolment->id)
            ->whereIn('module_item_id', $items->pluck('id')->all())
            ->pluck('module_item_id');

        foreach ($ticked as $id) {
            $done[(string) $id] = true;
        }

        $assignments = $items->filter(static fn (ModuleItem $item): bool => $item->type === ItemType::Assignment);

        if ($assignments->isNotEmpty()) {
            $submitted = AssignmentSubmission::query()
                ->where('enrolment_id', $enrolment->id)
                ->whereIn('module_item_id', $assignments->pluck('id')->all())
                ->pluck('module_item_id');

            foreach ($submitted as $id) {
                $done[(string) $id] = true;
            }
        }

        $quizzes = $items->filter(static fn (ModuleItem $item): bool => $item->type === ItemType::Quiz);

        if ($quizzes->isNotEmpty()) {
            $passed = QuizAttempt::query()
                ->where('enrolment_id', $enrolment->id)
                ->where('passed', true)
                ->whereIn('module_item_id', $quizzes->pluck('id')->all())
                ->pluck('module_item_id');

            foreach ($passed as $id) {
                $done[(string) $id] = true;
            }
        }

        // Only a session of the learner's own cohort counts.
        $live = $items->filter(static fn (ModuleItem $item): bool => $item->type === ItemType::LiveClass
            && $item->classSession !== null
            && $item->classSession->cohort_id === $enrolment->cohort_id);

        if ($live->isNotEmpty()) {
            $present = SessionAttendance::query()
                ->where('enrolment_id', $enrolment->id)
                ->where('present', true)
                ->whereIn('class_session_id', $live->pluck('class_session_id')->all())
                ->pluck('class_session_id')
                ->flip();

            foreach ($live as $item) {
                if ($present->has($item->class_session_id)) {
                    $done[$item->id] = true;
                }
            }
        }

        return $done;
    }
}
