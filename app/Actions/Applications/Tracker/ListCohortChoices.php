<?php

declare(strict_types=1);

namespace App\Actions\Applications\Tracker;

use App\Enums\CohortStatus;
use App\Models\Application;
use App\Models\Cohort;

/**
 * Open cohorts of the application's programme that still have a seat.
 */
final class ListCohortChoices
{
    public function __construct(private readonly BuildTracker $tracker) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function handle(Application $application): array
    {
        return Cohort::query()
            ->where('programme_id', $application->programme_id)
            ->where('status', CohortStatus::Open->value)
            ->orderBy('start_date')
            ->get()
            ->filter(static fn (Cohort $cohort): bool => $cohort->seats_available > 0 || $cohort->id === $application->cohort_id)
            ->map(fn (Cohort $cohort): array => [
                ...$this->tracker->cohort($cohort),
                'seats_left' => $cohort->seats_available,
                'selected' => $cohort->id === $application->cohort_id,
            ])
            ->values()
            ->all();
    }
}
