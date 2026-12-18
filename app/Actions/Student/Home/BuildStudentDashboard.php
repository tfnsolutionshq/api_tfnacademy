<?php

declare(strict_types=1);

namespace App\Actions\Student\Home;

use App\Actions\Student\Shared\ShortName;
use App\Enums\ClassroomPostType;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\CohortFacilitator;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;

/**
 * The home screen of one cohort. Reads only; a fixed number of queries however much data there is.
 *
 * Pieces that belong to later stages are returned as null, so the response shape will not change when they land:
 * TODO(stage 7) next_content_item, TODO(stage 8) assignments, TODO(stage 9) quizzes,
 * TODO(stage 14/15) points, streak and badges. Completion is the staff-recorded figure until stage 13 computes one.
 */
final class BuildStudentDashboard
{
    private const SESSION_LIMIT = 3;

    private const ANNOUNCEMENT_LIMIT = 2;

    /**
     * @return array<string, mixed>
     */
    public function handle(Enrolment $enrolment): array
    {
        $cohort = $enrolment->cohort;
        $programme = $enrolment->programme;
        $cohortId = (string) $enrolment->cohort_id;

        $sessions = ClassSession::query()
            ->where('cohort_id', $cohortId)
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::SESSION_LIMIT)
            ->get();

        // Pinned first, then newest. Removed posts and replies never show.
        $announcements = ClassroomPost::query()
            ->where('cohort_id', $cohortId)
            ->where('type', ClassroomPostType::Announcement->value)
            ->whereNull('parent_id')
            ->whereNull('removed_at')
            ->with('author:id,name')
            ->orderByRaw('pinned_at IS NULL')
            ->orderByDesc('pinned_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::ANNOUNCEMENT_LIMIT)
            ->get();

        $facilitators = CohortFacilitator::query()
            ->where('cohort_id', $cohortId)
            ->with('user:id,name,is_active')
            ->get()
            ->filter(static fn (CohortFacilitator $row): bool => $row->user !== null && $row->user->is_active)
            ->sortBy(static fn (CohortFacilitator $row): string => $row->role->value.'|'.$row->user?->name)
            ->values();

        $completion = EnrolmentAssessment::query()->where('enrolment_id', $enrolment->id)->value('completion_percent');

        return [
            'enrolment' => ['id' => $enrolment->id, 'status' => $enrolment->status->value],
            'programme' => $programme === null ? null : ['id' => $programme->id, 'name' => $programme->name, 'slug' => $programme->slug],
            'cohort' => $cohort === null ? null : [
                'id' => $cohort->id,
                'name' => $cohort->name,
                'status' => $cohort->status->value,
                'start_date' => $cohort->start_date?->toDateString(),
                'end_date' => $cohort->end_date?->toDateString(),
                'whatsapp_link' => $cohort->whatsapp_link,
            ],
            'server_time' => now()->toIso8601String(),
            'completion_percent' => $completion === null ? null : (int) $completion,
            'next_content_item' => null,
            'upcoming_sessions' => $sessions->map(static fn (ClassSession $session): array => [
                'id' => $session->id,
                'title' => $session->title,
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'mode' => $session->mode->value,
                'location' => $session->location,
                'link' => $session->link,
            ])->all(),
            'assignments' => null,
            'quizzes' => null,
            'announcements' => $announcements->map(static fn (ClassroomPost $post): array => [
                'id' => $post->id,
                'body' => $post->body,
                'pinned' => $post->pinned_at !== null,
                'posted_by_staff' => $post->posted_as_admin,
                'author' => $post->author === null
                    ? null
                    : ($post->posted_as_admin ? $post->author->name : ShortName::of($post->author->name)),
                'created_at' => $post->created_at?->toIso8601String(),
            ])->all(),
            'facilitators' => $facilitators->map(static fn (CohortFacilitator $row): array => [
                'name' => (string) $row->user?->name,
                'role' => $row->role->value,
            ])->all(),
            'points' => null,
            'streak' => null,
            'badges' => null,
        ];
    }
}
