<?php

declare(strict_types=1);

namespace App\Actions\Admin\Reports;

use App\Enums\CohortStatus;
use App\Enums\EnrolmentStatus;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\SessionAttendance;
use Carbon\CarbonImmutable;

/**
 * Running cohorts only. Progress is the completion staff recorded; there is no learner activity tracking.
 *
 * At risk: recorded completion below 50%, or present at none of the sessions marked in the last 5 days.
 */
final class CohortHealthReport
{
    public const LOW_PROGRESS_BELOW = 50;

    public const INACTIVE_DAYS = 5;

    /**
     * @return list<array<string, mixed>>
     */
    public function handle(): array
    {
        $since = CarbonImmutable::now('UTC')->subDays(self::INACTIVE_DAYS);

        return array_values(Cohort::query()
            ->with('programme')
            ->where('status', CohortStatus::Running->value)
            ->orderBy('start_date')
            ->get()
            ->map(function (Cohort $cohort) use ($since): array {
                $members = Enrolment::query()
                    ->with('application')
                    ->where('cohort_id', $cohort->id)
                    ->where('status', EnrolmentStatus::Active->value)
                    ->get();

                $sessions = ClassSession::query()->where('cohort_id', $cohort->id)->whereHas('attendances')->get(['id', 'starts_at']);
                $recent = $sessions->filter(static fn (ClassSession $s): bool => $s->starts_at->gte($since) && $s->starts_at->lte(now()))
                    ->pluck('id')->all();

                $present = SessionAttendance::query()
                    ->whereIn('class_session_id', $sessions->pluck('id'))
                    ->whereIn('enrolment_id', $members->pluck('id'))
                    ->where('present', true)
                    ->get(['enrolment_id', 'class_session_id'])
                    ->groupBy('enrolment_id');

                $completion = EnrolmentAssessment::query()
                    ->whereIn('enrolment_id', $members->pluck('id'))
                    ->whereNotNull('completion_percent')
                    ->pluck('completion_percent', 'enrolment_id');

                $atRisk = [];

                foreach ($members as $member) {
                    $reasons = [];
                    $progress = $completion->get($member->id);

                    if ($progress !== null && (int) $progress < self::LOW_PROGRESS_BELOW) {
                        $reasons[] = 'low_progress';
                    }

                    $attendedRecently = ($present->get($member->id)?->whereIn('class_session_id', $recent)->count() ?? 0) > 0;

                    if ($recent !== [] && ! $attendedRecently) {
                        $reasons[] = 'inactive';
                    }

                    if ($reasons !== []) {
                        $atRisk[] = ['enrolment_id' => $member->id, 'name' => $member->application?->name, 'reasons' => $reasons];
                    }
                }

                $marks = $members->count() * $sessions->count();
                $attended = $present->sum(static fn ($rows): int => $rows->count());

                return [
                    'cohort_id' => $cohort->id,
                    'name' => $cohort->name,
                    'programme' => $cohort->programme->name ?? null,
                    'learners' => $members->count(),
                    'average_progress_percent' => $completion->isEmpty() ? null : round((float) $completion->avg(), 1),
                    // Unmarked counts as absent, as for certificates.
                    'attendance_percent' => $marks === 0 ? null : round($attended * 100 / $marks, 1),
                    'at_risk_count' => count($atRisk),
                    'at_risk' => $atRisk,
                ];
            })
            ->all());
    }
}
