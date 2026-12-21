<?php

declare(strict_types=1);

namespace App\Actions\Student\Progress;

use App\Actions\Student\Learn\CalculateCompletion;
use App\Enums\CertificateStatus;
use App\Enums\QuizAttemptStatus;
use App\Models\Certificate;
use App\Models\ClassroomLike;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\ItemCompletion;
use App\Models\QuizAttempt;
use App\Models\SessionAttendance;
use App\Models\StudentStreak;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Badges of one enrolment, worked out from real records every time they are asked for (nothing is stored, so nothing can
 * be farmed or left stale). `earned_at` is the date of the record that earned it, or null where no single record does.
 * The rules, all approved:
 *  - first-lesson:     marked a video or document done.
 *  - quiz-ace:         passed a quiz with 100%.
 *  - week-streak:      reached a 7-day streak (the learner's own, across cohorts).
 *  - full-attendance:  present at every session where attendance was taken, with at least 5 such sessions. Shown while true.
 *  - course-complete:  course completion is 100%.
 *  - certified:        holds an issued (not revoked) certificate for this enrolment.
 *  - helpful:          own, visible classroom posts and replies in this cohort have 10 or more likes from other members.
 */
final class BuildBadges
{
    public const MIN_ATTENDANCE_SESSIONS = 5;

    public const HELPFUL_LIKES = 10;

    public const STREAK_DAYS = 7;

    public function __construct(private readonly CalculateCompletion $completion) {}

    /**
     * @return list<array{key: string, name: string, description: string, earned: bool, earned_at: string|null}>
     */
    public function handle(Enrolment $enrolment, ?StudentStreak $streak, ?int $completionPercent = null): array
    {
        $completionPercent ??= $this->completion->handle($enrolment)['percent'];

        $facts = $this->facts($enrolment);
        $firstLesson = $facts->first_lesson;
        $quizAce = $facts->quiz_ace;
        $certificate = $facts->certificate;
        $recorded = (int) $facts->recorded;
        $attended = (int) $facts->attended;
        $likes = (int) $facts->likes;

        return [
            $this->badge('first-lesson', 'First lesson', 'Finished your first video or document.', $firstLesson !== null, $firstLesson),
            $this->badge('quiz-ace', 'Quiz ace', 'Passed a quiz with a perfect score.', $quizAce !== null, $quizAce),
            $this->badge(
                'week-streak',
                'Week streak',
                'Learned on 7 days in a row.',
                $streak?->reached_seven_on !== null || (int) $streak?->longest_streak >= self::STREAK_DAYS,
                $streak?->reached_seven_on?->toDateString(),
            ),
            $this->badge(
                'full-attendance',
                'Full attendance',
                'Present at every class so far (after at least '.self::MIN_ATTENDANCE_SESSIONS.' classes).',
                $recorded >= self::MIN_ATTENDANCE_SESSIONS && $attended === $recorded,
                null,
            ),
            $this->badge('course-complete', 'Course complete', 'Finished every lesson in the course.', $completionPercent === 100, null),
            $this->badge('certified', 'Certified', 'Earned your certificate.', $certificate !== null, $certificate),
            $this->badge('helpful', 'Helpful voice', 'Your classroom posts got '.self::HELPFUL_LIKES.' likes from classmates.', $likes >= self::HELPFUL_LIKES, null),
        ];
    }

    /**
     * @return array{key: string, name: string, description: string, earned: bool, earned_at: string|null}
     */
    private function badge(string $key, string $name, string $description, bool $earned, mixed $at): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'description' => $description,
            'earned' => $earned,
            'earned_at' => $earned && $at !== null ? Carbon::parse((string) $at)->utc()->toIso8601String() : null,
        ];
    }

    /**
     * Everything the badge rules read, in ONE query (a set of scalar subqueries), so the home screen and the progress
     * screen cost the same however many records there are.
     *
     * Attendance is the certificate definition: sessions of the cohort where attendance was taken, and how many of them
     * this learner attended.
     */
    private function facts(Enrolment $enrolment): object
    {
        $cohortId = $enrolment->cohort_id;
        $inCohort = fn (Builder $query, string $column): Builder => $cohortId === null
            ? $query->whereRaw('1 = 0')
            : $query->where($column, $cohortId);

        $recordedSessions = fn (): Builder => $inCohort(ClassSession::query(), 'cohort_id')->whereHas('attendances');

        $likes = ClassroomLike::query()
            ->join('classroom_posts as p', 'p.id', '=', 'classroom_likes.classroom_post_id')
            ->whereNull('p.removed_at')
            ->where('p.posted_as_admin', false)
            ->where('p.author_id', $enrolment->user_id)
            ->where('classroom_likes.user_id', '!=', $enrolment->user_id);

        $row = DB::query()
            ->selectSub(ItemCompletion::query()->where('enrolment_id', $enrolment->id)->selectRaw('min(completed_at)'), 'first_lesson')
            ->selectSub(
                QuizAttempt::query()
                    ->where('enrolment_id', $enrolment->id)
                    ->where('status', QuizAttemptStatus::Submitted->value)
                    ->where('passed', true)
                    ->where('percent', '>=', 100)
                    ->selectRaw('min(submitted_at)'),
                'quiz_ace',
            )
            ->selectSub(
                Certificate::query()->where('enrolment_id', $enrolment->id)->where('status', CertificateStatus::Valid->value)->selectRaw('min(issued_at)'),
                'certificate',
            )
            ->selectSub($recordedSessions()->selectRaw('count(*)'), 'recorded')
            ->selectSub(
                SessionAttendance::query()
                    ->where('enrolment_id', $enrolment->id)
                    ->where('present', true)
                    ->whereIn('class_session_id', $recordedSessions()->select('class_sessions.id'))
                    ->selectRaw('count(*)'),
                'attended',
            )
            ->selectSub($inCohort($likes, 'p.cohort_id')->selectRaw('count(*)'), 'likes')
            ->first();

        return $row ?? (object) ['first_lesson' => null, 'quiz_ace' => null, 'certificate' => null, 'recorded' => 0, 'attended' => 0, 'likes' => 0];
    }
}
