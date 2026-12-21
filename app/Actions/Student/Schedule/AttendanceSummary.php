<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\SessionAttendance;
use Illuminate\Database\Eloquent\Collection;

/**
 * Attendance per cohort, defined exactly as certificate eligibility defines it: marked present / sessions of that cohort
 * where attendance was taken. Sessions nobody marked do not count against anyone. Two queries however many cohorts.
 */
final class AttendanceSummary
{
    /**
     * @param  Collection<string, Enrolment>  $enrolments  keyed by cohort id
     * @return list<array<string, mixed>>
     */
    public function handle(Collection $enrolments): array
    {
        if ($enrolments->isEmpty()) {
            return [];
        }

        $recorded = ClassSession::query()
            ->whereIn('cohort_id', $enrolments->keys()->all())
            ->whereHas('attendances')
            ->selectRaw('cohort_id, count(*) as total')
            ->groupBy('cohort_id')
            ->pluck('total', 'cohort_id');

        $present = SessionAttendance::query()
            ->join('class_sessions as s', 's.id', '=', 'session_attendances.class_session_id')
            ->join('enrolments as e', 'e.id', '=', 'session_attendances.enrolment_id')
            ->whereIn('e.id', $enrolments->pluck('id')->all())
            ->whereColumn('s.cohort_id', 'e.cohort_id')
            ->where('session_attendances.present', true)
            ->selectRaw('e.cohort_id as cohort_id, count(*) as total')
            ->groupBy('e.cohort_id')
            ->pluck('total', 'cohort_id');

        return $enrolments->map(static function (Enrolment $enrolment, string $cohortId) use ($recorded, $present): array {
            $total = (int) ($recorded[$cohortId] ?? 0);
            $attended = min($total, (int) ($present[$cohortId] ?? 0));

            return [
                'cohort' => ['id' => $cohortId, 'name' => $enrolment->cohort?->name],
                'programme' => $enrolment->cohort?->programme === null ? null : ['id' => $enrolment->cohort->programme->id, 'name' => $enrolment->cohort->programme->name],
                'sessions_recorded' => $total,
                'present' => $attended,
                'absent' => $total - $attended,
                'percent' => $total === 0 ? null : round($attended * 100 / $total, 1),
            ];
        })->sortBy(static fn (array $row): string => (string) $row['cohort']['name'])->values()->all();
    }
}
