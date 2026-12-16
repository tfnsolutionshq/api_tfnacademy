<?php

declare(strict_types=1);

namespace App\Actions\Scholarships;

use App\Models\Programme;
use App\Models\Scholarship;
use App\Models\Setting;
use App\Support\Money;

/**
 * Lists active scholarships along with computed coverage against the effective course fee.
 */
final class ListScholarships
{
    public function __construct(
        private readonly ComputeScholarshipCoverage $computeCoverage,
    ) {}

    /**
     * @return list<array{scholarship: Scholarship, course_fee: Money, coverage: Money, balance: Money}>
     */
    public function handle(?string $programmeSlug = null): array
    {
        $courseFee = $this->resolveCourseFee($programmeSlug);

        return Scholarship::query()
            ->active()
            ->orderBy('sort_order')
            ->get()
            ->map(function (Scholarship $scholarship) use ($courseFee): array {
                $computed = $this->computeCoverage->handle(
                    $scholarship,
                    $courseFee->kobo(),
                    $courseFee->currency(),
                );

                return [
                    'scholarship' => $scholarship,
                    'course_fee' => $computed['course_fee'],
                    'coverage' => $computed['coverage'],
                    'balance' => $computed['balance'],
                ];
            })
            ->values()
            ->all();
    }

    public function resolveCourseFee(?string $programmeSlug = null): Money
    {
        $defaultFeeKobo = Setting::courseFeeKobo();
        $currency = Setting::currency();

        if ($programmeSlug !== null && trim($programmeSlug) !== '') {
            $programme = Programme::query()
                ->published()
                ->with('openCohort')
                ->where('slug', trim($programmeSlug))
                ->first();

            if ($programme?->openCohort !== null) {
                return $programme->openCohort->effectiveMoney($defaultFeeKobo, $programme);
            }

            $defaultFeeKobo = $programme->price_override_kobo ?? $defaultFeeKobo;
        }

        return Money::fromKobo($defaultFeeKobo, $currency);
    }
}
