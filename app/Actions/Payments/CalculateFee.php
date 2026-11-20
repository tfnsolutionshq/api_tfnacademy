<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Scholarships\ComputeScholarshipCoverage;
use App\Enums\ApplicationType;
use App\Enums\PromoCodeType;
use App\Models\Application;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Support\Money;

/**
 * Computes programme fee (cohort override or default setting), scholarship reduction,
 * promo discount (percent rounded half-up, flat capped at fee), and final amount due.
 */
final class CalculateFee
{
    public function __construct(
        private readonly ComputeScholarshipCoverage $computeScholarshipCoverage,
    ) {}

    /**
     * @return array{
     *     base_fee: Money,
     *     scholarship_coverage: Money,
     *     fee: Money,
     *     discount: Money,
     *     amount_due: Money,
     *     currency: string
     * }
     */
    public function handle(Application $application, ?PromoCode $promoCode = null): array
    {
        $application->loadMissing(['cohort', 'scholarship']);

        $currency = ($application->cohort?->currency !== null && $application->cohort->currency !== '')
            ? $application->cohort->currency
            : Setting::currency();

        $baseFeeKobo = $application->cohort?->effectiveFeeKobo() ?? Setting::courseFeeKobo();
        $baseFee = Money::fromKobo($baseFeeKobo, $currency);

        if ($application->type === ApplicationType::Scholarship && $application->scholarship !== null) {
            $computed = $this->computeScholarshipCoverage->handle(
                $application->scholarship,
                $baseFee->kobo(),
                $currency,
            );
            $scholarshipCoverage = $computed['coverage'];
            $fee = $computed['balance'];
        } else {
            $scholarshipCoverage = Money::fromKobo(0, $currency);
            $fee = $baseFee;
        }

        $discount = Money::fromKobo(0, $currency);
        if ($promoCode !== null) {
            $discount = match ($promoCode->type) {
                PromoCodeType::Percent => $fee->percentage(max(0, min(100, (int) $promoCode->value))),
                PromoCodeType::Flat => Money::fromKobo(min(max(0, (int) $promoCode->value), $fee->kobo()), $currency),
            };
        }

        $amountDue = $fee->subtractCapped($discount);

        return [
            'base_fee' => $baseFee,
            'scholarship_coverage' => $scholarshipCoverage,
            'fee' => $fee,
            'discount' => $discount,
            'amount_due' => $amountDue,
            'currency' => $currency,
        ];
    }
}
