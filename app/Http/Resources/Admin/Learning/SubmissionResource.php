<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Learning;

use App\Http\Resources\Admin\AdminResource;
use App\Models\AssignmentSubmission;
use Illuminate\Http\Request;

/**
 * Staff see the whole submission, including who sent it. The learner view is a separate, narrower thing.
 *
 * @mixin AssignmentSubmission
 */
class SubmissionResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->enrolment->user;
        $cohort = $this->enrolment->cohort;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'notes' => $this->notes,
            'link' => $this->link,
            'is_late' => $this->is_late,
            'submitted_at' => $this->iso($this->submitted_at),
            'score' => $this->score,
            'max_score' => $this->item->max_score,
            'feedback' => $this->feedback,
            'graded_at' => $this->iso($this->graded_at),
            'item' => ['id' => $this->item->id, 'title' => $this->item->title, 'due_at' => $this->iso($this->item->due_at)],
            'module' => ['id' => $this->item->module->id, 'name' => $this->item->module->name],
            'student' => $user === null ? null : ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'cohort' => $cohort === null ? null : ['id' => $cohort->id, 'name' => $cohort->name],
        ];
    }
}
