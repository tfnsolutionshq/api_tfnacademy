<?php

declare(strict_types=1);

namespace App\Actions\Student\Home;

use App\Actions\Student\Learn\CalculateCompletion;
use App\Actions\Student\Learn\CompletedItems;
use App\Actions\Student\Learn\LearningCatalogue;
use App\Actions\Student\Learn\UnlockRule;
use App\Actions\Student\Progress\BuildBadges;
use App\Actions\Student\Quiz\QuizSummary;
use App\Actions\Student\Schedule\SessionLinkWindow;
use App\Actions\Student\Shared\ShortName;
use App\Actions\Student\Streak\StreakStatus;
use App\Enums\ClassroomPostType;
use App\Enums\ItemType;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\CohortFacilitator;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\ModuleItem;
use App\Models\PointAward;
use App\Models\ProgrammeLevel;
use App\Models\QuizAttempt;
use App\Models\StudentStreak;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The home screen of one cohort. Reads only; a fixed number of queries however much data there is.
 *
 * Pieces that belong to later stages are returned as null, so the response shape will not change when they land.
 * Points, streak and badges (stage 9) are filled in from the points ledger, the streak row and the badge rules.
 * Completion comes from the shared {@see CalculateCompletion}; where the course has no content yet it falls back to the
 * figure staff recorded.
 */
final class BuildStudentDashboard
{
    private const ASSIGNMENT_LIMIT = 5;

    public function __construct(
        private readonly LearningCatalogue $catalogue,
        private readonly CompletedItems $completed,
        private readonly CalculateCompletion $completion,
        private readonly UnlockRule $unlock,
        private readonly SessionLinkWindow $linkWindow,
        private readonly StreakStatus $streaks,
        private readonly BuildBadges $badges,
    ) {}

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

        $levels = $this->catalogue->levels($enrolment);
        $items = CalculateCompletion::items($levels);
        $done = $this->completed->handle($enrolment, $items);
        $progress = $this->completion->handle($enrolment, $levels, $done);
        $attempts = $this->quizAttempts($enrolment, $items);

        $streak = StudentStreak::query()->where('user_id', $enrolment->user_id)->first();

        $completion = $progress['percent']
            ?? EnrolmentAssessment::query()->where('enrolment_id', $enrolment->id)->value('completion_percent');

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
            'progress' => ['completed' => $progress['completed'], 'total' => $progress['total']],
            'next_content_item' => $this->nextItem($enrolment, $levels, $done, $attempts),
            'upcoming_sessions' => $sessions->map(fn (ClassSession $session): array => [
                'id' => $session->id,
                'title' => $session->title,
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'mode' => $session->mode->value,
                'location' => $session->location,
                'link' => $this->linkWindow->link($session),
                'link_visible_from' => $this->linkWindow->visibleFrom($session)?->utc()->toIso8601String(),
            ])->all(),
            'assignments' => $this->assignments($enrolment, $levels, $done),
            'quizzes' => $this->quizzes($enrolment, $levels, $done, $attempts),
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
            'points' => ['total' => (int) PointAward::query()->where('enrolment_id', $enrolment->id)->sum('points')],
            'streak' => $this->streaks->handle($streak),
            'badges' => $this->badges->handle($enrolment, $streak, $progress['percent']),
        ];
    }

    /**
     * The first item in course order that is open, not finished and can be done now. A quiz with no attempts left is skipped.
     *
     * @param  EloquentCollection<int, ProgrammeLevel>  $levels
     * @param  array<string, true>  $done
     * @param  array<string, list<QuizAttempt>>  $attempts
     * @return array<string, mixed>|null
     */
    private function nextItem(Enrolment $enrolment, EloquentCollection $levels, array $done, array $attempts): ?array
    {
        foreach ($levels as $level) {
            foreach ($level->modules as $module) {
                if ($this->unlock->state($module, $enrolment)['locked']) {
                    continue;
                }

                foreach ($module->items as $item) {
                    if (isset($done[$item->id]) || ($item->type === ItemType::Quiz && ! $this->canAttempt($item, $attempts))) {
                        continue;
                    }

                    return [
                        'id' => $item->id,
                        'type' => $item->type->value,
                        'title' => $item->title,
                        'duration_minutes' => $item->duration_minutes,
                        'module' => ['id' => $module->id, 'name' => $module->name],
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Assignments not yet submitted, in open modules: still due, and past their due date.
     *
     * @param  EloquentCollection<int, ProgrammeLevel>  $levels
     * @param  array<string, true>  $done
     * @return array{due: list<array<string, mixed>>, overdue: list<array<string, mixed>>}
     */
    private function assignments(Enrolment $enrolment, EloquentCollection $levels, array $done): array
    {
        $now = now();
        $open = [];

        foreach ($levels as $level) {
            foreach ($level->modules as $module) {
                if ($this->unlock->state($module, $enrolment)['locked']) {
                    continue;
                }

                foreach ($module->items as $item) {
                    if ($item->type === ItemType::Assignment && ! isset($done[$item->id])) {
                        $open[] = $item;
                    }
                }
            }
        }

        usort($open, static fn (ModuleItem $a, ModuleItem $b): int => [$a->due_at?->format('Y-m-d H:i:s') ?? '9999-12-31 00:00:00', $a->id] <=> [$b->due_at?->format('Y-m-d H:i:s') ?? '9999-12-31 00:00:00', $b->id]);

        $due = [];
        $overdue = [];

        foreach ($open as $item) {
            $row = [
                'id' => $item->id,
                'title' => $item->title,
                'due_at' => $item->due_at?->toIso8601String(),
                'max_score' => $item->max_score,
            ];

            if ($item->due_at instanceof CarbonInterface && $item->due_at->lessThan($now)) {
                $overdue[] = $row;
            } else {
                $due[] = $row;
            }
        }

        return [
            'due' => array_slice($due, 0, self::ASSIGNMENT_LIMIT),
            'overdue' => array_slice($overdue, 0, self::ASSIGNMENT_LIMIT),
        ];
    }

    /**
     * All of the learner's attempts, grouped by quiz (without the snapshot). Skipped when the course has no quiz.
     *
     * @param  Collection<int, ModuleItem>  $items
     * @return array<string, list<QuizAttempt>>
     */
    private function quizAttempts(Enrolment $enrolment, Collection $items): array
    {
        if (! $items->contains(static fn (ModuleItem $item): bool => $item->type === ItemType::Quiz)) {
            return [];
        }

        $grouped = [];

        foreach (QuizAttempt::query()->where('enrolment_id', $enrolment->id)->get(QuizSummary::ATTEMPT_COLUMNS) as $attempt) {
            $grouped[$attempt->module_item_id][] = $attempt;
        }

        return $grouped;
    }

    /**
     * @param  array<string, list<QuizAttempt>>  $attempts
     */
    private function canAttempt(ModuleItem $item, array $attempts): bool
    {
        $mine = $attempts[$item->id] ?? [];
        $left = QuizSummary::attemptsLeft($item, count($mine));

        return array_filter($mine, static fn (QuizAttempt $attempt): bool => $attempt->isOpen()) !== [] || $left === null || $left > 0;
    }

    /**
     * Quizzes in open modules that are not passed yet: ones to start (up to five) and attempts running now.
     *
     * @param  EloquentCollection<int, ProgrammeLevel>  $levels
     * @param  array<string, true>  $done
     * @param  array<string, list<QuizAttempt>>  $attempts
     * @return array{available: list<array<string, mixed>>, in_progress: list<array<string, mixed>>}
     */
    private function quizzes(Enrolment $enrolment, EloquentCollection $levels, array $done, array $attempts): array
    {
        $available = [];
        $running = [];

        foreach ($levels as $level) {
            foreach ($level->modules as $module) {
                if ($this->unlock->state($module, $enrolment)['locked']) {
                    continue;
                }

                foreach ($module->items as $item) {
                    if ($item->type !== ItemType::Quiz || isset($done[$item->id])) {
                        continue;
                    }

                    $mine = $attempts[$item->id] ?? [];
                    $open = collect($mine)->first(static fn (QuizAttempt $attempt): bool => $attempt->isOpen());

                    if ($open instanceof QuizAttempt) {
                        $running[] = ['attempt_id' => $open->id, 'item_id' => $item->id, 'title' => $item->title, 'expires_at' => $open->expires_at->toIso8601String()];

                        continue;
                    }

                    $left = QuizSummary::attemptsLeft($item, count($mine));

                    if ($left === null || $left > 0) {
                        $available[] = [
                            'id' => $item->id,
                            'title' => $item->title,
                            'module' => ['id' => $module->id, 'name' => $module->name],
                            'time_limit_minutes' => $item->time_limit_minutes,
                            'pass_percent' => $item->pass_percent,
                            'attempts_left' => $left,
                        ];
                    }
                }
            }
        }

        return ['available' => array_slice($available, 0, self::ASSIGNMENT_LIMIT), 'in_progress' => $running];
    }
}
