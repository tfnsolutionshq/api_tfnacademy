<?php

declare(strict_types=1);

namespace App\Actions\Applications;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Computes the scholarship decision due timestamp by adding N working days (skipping weekends).
 */
final class ComputeDecisionDueDate
{
    public function handle(?CarbonImmutable $from = null, ?int $workingDays = null): CarbonImmutable
    {
        $start = ($from ?? CarbonImmutable::now('UTC'))->toImmutable();
        $days = $workingDays ?? $this->configuredWorkingDays();

        if ($days < 0) {
            throw new InvalidArgumentException('Working days cannot be negative.');
        }

        $cursor = $start;
        $remaining = $days;

        while ($remaining > 0) {
            $cursor = $cursor->addDay();

            if (! $cursor->isWeekend()) {
                $remaining--;
            }
        }

        return $cursor;
    }

    private function configuredWorkingDays(): int
    {
        $setting = Setting::getValue('scholarship_decision_working_days');

        if ($setting !== null) {
            return (int) $setting;
        }

        return (int) config('tfn.scholarship_decision_working_days', 5);
    }
}
