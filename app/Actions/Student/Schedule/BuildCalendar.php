<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Models\ClassSession;
use App\Support\Calendar\Ics;

/**
 * Writes class sessions as an iCalendar file: UTC times, CRLF line endings, escaped text, folded lines.
 * `UID` is stable (session id) and `SEQUENCE` follows the session's last change, so a rescheduled session replaces the
 * event a learner already added. The meeting link goes in only when `$withLinks` is true and its window is open; a
 * subscription feed passes false, because a calendar app cannot honour the window and a leaked feed URL must not leak links.
 */
final class BuildCalendar
{
    public function __construct(private readonly SessionLinkWindow $window) {}

    /**
     * @param  iterable<ClassSession>  $sessions
     */
    public function handle(iterable $sessions, bool $withLinks, ?string $calendarName = null): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//TFN Academy//Student schedule//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
        ];

        if ($calendarName !== null) {
            $lines[] = 'X-WR-CALNAME:'.Ics::escape($calendarName);
            $lines[] = 'X-WR-TIMEZONE:UTC';
        }

        foreach ($sessions as $session) {
            array_push($lines, ...$this->event($session, $withLinks));
        }

        $lines[] = 'END:VCALENDAR';

        return implode(Ics::EOL, array_map(Ics::fold(...), $lines)).Ics::EOL;
    }

    /**
     * @return list<string>
     */
    private function event(ClassSession $session, bool $withLinks): array
    {
        $link = $withLinks ? $this->window->link($session) : null;
        $online = $session->mode->value === 'online';
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $updated = $session->updated_at ?? $session->starts_at;
        $where = $session->location !== null && trim($session->location) !== '' ? trim($session->location) : null;

        $description = array_values(array_filter([
            $session->cohort !== null ? 'Cohort: '.$session->cohort->name : null,
            $session->cohort?->programme !== null ? 'Programme: '.$session->cohort->programme->name : null,
            'Mode: '.($online ? 'Online' : 'In person'),
            $where !== null ? 'Where: '.$where : null,
            $link !== null
                ? 'Join: '.$link
                : ($online && $this->window->hasLink($session) ? 'The meeting link appears in the TFN Academy app shortly before the class.' : null),
        ]));

        $location = $where ?? $link ?? ($online ? 'Online' : null);

        $event = [
            'BEGIN:VEVENT',
            'UID:'.Ics::raw($session->id).'@'.(is_string($host) && $host !== '' ? $host : 'tfn-academy'),
            'DTSTAMP:'.Ics::utc($updated),
            'DTSTART:'.Ics::utc($session->starts_at),
            'DTEND:'.Ics::utc($session->ends_at),
            'SEQUENCE:'.max(0, $updated->getTimestamp()),
            'SUMMARY:'.Ics::escape($session->title),
            'DESCRIPTION:'.Ics::escape(implode("\n", $description)),
        ];

        if ($location !== null) {
            $event[] = 'LOCATION:'.Ics::escape($location);
        }

        if ($link !== null) {
            $event[] = 'URL:'.Ics::raw($link);
        }

        array_push($event, 'STATUS:CONFIRMED', 'TRANSP:OPAQUE', 'END:VEVENT');

        return $event;
    }
}
