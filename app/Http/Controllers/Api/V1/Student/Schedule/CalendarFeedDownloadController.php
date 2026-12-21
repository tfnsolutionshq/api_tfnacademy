<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Schedule;

use App\Actions\Student\Schedule\BuildCalendar;
use App\Actions\Student\Schedule\OwnSchedule;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\CalendarFeedToken;
use App\Models\User;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The calendar subscription feed. Authorised only by the secret in the URL (compared as a hash), and then re-checked
 * like every other student route: the account must be active, set up, and still hold the permissions. Any failure is the
 * same 404, so nothing is learned from guessing. The feed holds the learner's own sessions only, never meeting links,
 * and is not cached or indexed.
 */
class CalendarFeedDownloadController extends ApiController
{
    /** Sessions that ended more than this many days ago are left out, and the file is capped. */
    private const PAST_DAYS = 30;

    private const MAX_EVENTS = 500;

    public function __invoke(string $token, OwnSchedule $own, BuildCalendar $calendar): Response
    {
        $row = CalendarFeedToken::query()->where('token_hash', hash('sha256', $token))->with('user')->first();
        $user = $row?->user;

        if (! $row instanceof CalendarFeedToken || ! $user instanceof User
            || ! $user->is_active || $user->must_change_password
            || ! $user->can('student.access') || ! $user->can('student-schedule.view')) {
            throw new NotFoundHttpException;
        }

        // At most one write an hour, so polling does not turn into constant writes.
        if ($row->last_used_at === null || $row->last_used_at->lt(now()->subHour())) {
            $row->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $sessions = $own->sessions($own->enrolments($user))
            ->where('ends_at', '>=', now()->subDays(self::PAST_DAYS))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::MAX_EVENTS)
            ->get();

        return response($calendar->handle($sessions, false, 'TFN Academy classes'), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="tfn-academy.ics"',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
