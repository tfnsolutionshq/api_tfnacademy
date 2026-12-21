<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Models\ClassSession;
use App\Models\Setting;
use App\Support\Settings\SettingsRegistry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * When a learner may see an online session's meeting link: from `schedule.link_visible_minutes_before` minutes before the
 * start until the session ends. Before and after, the link is withheld. Every student-facing place that shows a session
 * (schedule, home screen, live-class item, calendar file) goes through here, so the rule cannot drift.
 * The setting is read once per request, and only when a session actually has a link.
 */
final class SessionLinkWindow
{
    public const KEY = 'schedule.link_visible_minutes_before';

    private ?int $minutes = null;

    public function minutes(): int
    {
        if ($this->minutes === null) {
            $row = Setting::query()->where('key', self::KEY)->first();
            $raw = $row instanceof Setting ? $row->typedValue() : SettingsRegistry::definitions()[self::KEY]['default'];
            $this->minutes = is_numeric($raw) ? max(0, (int) $raw) : 30;
        }

        return $this->minutes;
    }

    public function hasLink(ClassSession $session): bool
    {
        return $session->link !== null && trim($session->link) !== '';
    }

    /**
     * The moment the link appears; null when the session has no link.
     */
    public function visibleFrom(ClassSession $session): ?CarbonImmutable
    {
        if (! $this->hasLink($session)) {
            return null;
        }

        return CarbonImmutable::instance($session->starts_at)->subMinutes($this->minutes());
    }

    public function isOpen(ClassSession $session, ?CarbonInterface $now = null): bool
    {
        $from = $this->visibleFrom($session);

        if (! $from instanceof CarbonImmutable) {
            return false;
        }

        $now ??= now();

        return $now->greaterThanOrEqualTo($from) && $now->lessThan($session->ends_at);
    }

    /**
     * The link, or null while it is withheld.
     */
    public function link(ClassSession $session): ?string
    {
        return $this->isOpen($session) ? trim((string) $session->link) : null;
    }
}
