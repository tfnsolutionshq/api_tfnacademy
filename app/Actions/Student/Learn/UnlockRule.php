<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Models\Enrolment;
use App\Models\LevelModule;
use Carbon\CarbonImmutable;

/**
 * When a module opens for a cohort. A module with `unlock_week` N opens at the start of the cohort's start date plus
 * (N - 1) weeks, in the academy's display timezone. No week means open from the first day. A week on a cohort with no
 * start date stays closed until the cohort has one.
 */
final class UnlockRule
{
    /**
     * @return array{locked: bool, opens_at: CarbonImmutable|null}
     */
    public function state(LevelModule $module, Enrolment $enrolment): array
    {
        if ($module->unlock_week === null) {
            return ['locked' => false, 'opens_at' => null];
        }

        $start = $enrolment->cohort?->start_date;

        if ($start === null) {
            return ['locked' => true, 'opens_at' => null];
        }

        $opens = CarbonImmutable::parse($start->toDateString(), $this->timezone())
            ->startOfDay()
            ->addWeeks(max(0, $module->unlock_week - 1));

        return ['locked' => $opens->isFuture(), 'opens_at' => $opens->utc()];
    }

    private function timezone(): string
    {
        return (string) config('tfn.display_timezone', 'Africa/Lagos');
    }
}
