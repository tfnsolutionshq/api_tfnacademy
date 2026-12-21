<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\SessionAttendance;
use Illuminate\Database\Eloquent\Collection;

/**
 * The learner's attendance for sessions that have started, from the records staff keep. Two queries for a whole page.
 *
 *  - `present` / `absent`: attendance was taken for that session and the learner was marked so. A learner with no mark
 *    in a session where attendance was taken counts as absent (the certificate rule).
 *  - `not_recorded`: attendance was never taken for that session, so nobody is shown as absent.
 *  - null: the session has not started.
 */
final class AttendanceStatuses
{
    /**
     * @param  iterable<ClassSession>  $sessions
     * @param  Collection<string, Enrolment>  $enrolments  keyed by cohort id
     * @return array<string, string|null> session id => status
     */
    public function handle(iterable $sessions, Collection $enrolments): array
    {
        $now = now();
        $started = [];
        $result = [];

        foreach ($sessions as $session) {
            if ($session->starts_at->greaterThan($now)) {
                $result[$session->id] = null;

                continue;
            }

            $started[] = $session;
        }

        if ($started === []) {
            return $result;
        }

        $ids = array_map(static fn (ClassSession $session): string => $session->id, $started);
        $taken = SessionAttendance::query()->whereIn('class_session_id', $ids)->distinct()->pluck('class_session_id')->flip();
        $mine = SessionAttendance::query()
            ->whereIn('class_session_id', $ids)
            ->whereIn('enrolment_id', $enrolments->pluck('id')->all())
            ->get(['class_session_id', 'present'])
            ->mapWithKeys(static fn (SessionAttendance $row): array => [$row->class_session_id => (bool) $row->present]);

        foreach ($started as $session) {
            $result[$session->id] = ! $taken->has($session->id)
                ? 'not_recorded'
                : ($mine->get($session->id) === true ? 'present' : 'absent');
        }

        return $result;
    }
}
