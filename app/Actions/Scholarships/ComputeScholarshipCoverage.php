<?php

declare(strict_types=1);

namespace App\Actions\Scholarships;

use App\Models\Scholarship;
use App\Models\Setting;
use App\Support\Money;

/**
 * Computes scholarship tuition coverage and remaining balance in integer kobo.
 */
final class ComputeScholarshipCoverage
{
    /**
     * @return array{course_fee: Money, coverage: Money, balance: Money}
     */
    public function handle(
        Scholarship $scholarship,
        ?int $courseFeeKobo = null,
        ?string $currency = null,
    ): array {
        $resolvedCurrency = $currency ?? Setting::currency();
        $courseFee = Money::fromKobo(
            $courseFeeKobo ?? Setting::courseFeeKobo(),
            $resolvedCurrency,
        );

        $coverage = $courseFee->percentage($scholarship->percent);
        $balance = $courseFee->subtractCapped($coverage);

        return [
            'course_fee' => $courseFee,
            'coverage' => $coverage,
            'balance' => $balance,
        ];
    }
}
