<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Models\ClassSession;

/**
 * The learner's view of one class session: UTC and academy-local times, mode, place, the meeting link only inside its
 * window, and (for sessions that have started) the learner's own attendance mark. Nothing about any other learner.
 */
final class SessionPresenter
{
    public function __construct(private readonly SessionLinkWindow $window) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(ClassSession $session, ?string $attendance = null): array
    {
        $timezone = (string) config('tfn.display_timezone', 'Africa/Lagos');
        $now = now();
        $state = $session->starts_at->greaterThan($now) ? 'upcoming' : ($session->ends_at->greaterThan($now) ? 'in_progress' : 'ended');

        return [
            'id' => $session->id,
            'title' => $session->title,
            'state' => $state,
            'starts_at' => $session->starts_at->utc()->toIso8601String(),
            'ends_at' => $session->ends_at->utc()->toIso8601String(),
            'timezone' => $timezone,
            'starts_at_local' => $session->starts_at->setTimezone($timezone)->toIso8601String(),
            'ends_at_local' => $session->ends_at->setTimezone($timezone)->toIso8601String(),
            'mode' => $session->mode->value,
            'location' => $session->location,
            'link' => $this->window->link($session),
            'link_visible_from' => $this->window->visibleFrom($session)?->utc()->toIso8601String(),
            'cohort' => ['id' => $session->cohort_id, 'name' => $session->cohort?->name],
            'programme' => $session->cohort?->programme === null ? null : ['id' => $session->cohort->programme->id, 'name' => $session->cohort->programme->name],
            'attendance' => $attendance,
        ];
    }
}
