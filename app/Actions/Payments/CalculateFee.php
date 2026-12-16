<?php

declare(strict_types=1);

namespace App\Actions\Payments;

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
    /**
     * @return array{
     *     base_fee: Money,
     *     scholarship_coverage: Money,
     *     fee: Money,
     *     discount: Money,
     *     amount_due: Money,
     *     currency: string,
     *     discount_lines: list<array{type: string, label: string, code: string|null, percent: int|null, amount_kobo: int}>
     * }
     */
    public function handle(Application $application, ?PromoCode $promoCode = null): array
    {
        $application->loadMissing(['cohort', 'programme', 'scholarship']);

        $currency = ($application->cohort?->currency !== null && $application->cohort->currency !== '')
            ? $application->cohort->currency
            : Setting::currency();

        $baseFeeKobo = $application->cohort?->effectiveFeeKobo()
            ?? $application->programme->price_override_kobo
            ?? Setting::courseFeeKobo();
        $baseFee = Money::fromKobo($baseFeeKobo, $currency);

        $scholarshipCoverage = Money::fromKobo(0, $currency);
        $fee = $baseFee;
        $discountLines = [];

        if ($application->type === ApplicationType::Scholarship && $application->scholarship !== null) {
            $application->loadMissing('scholarshipDetail');

            $code = PromoCode::query()
                ->where('kind', PromoCode::KIND_SCHOLARSHIP)
                ->where('application_id', $application->id)
                ->latest()
                ->first();

            // A code finance has switched off revokes the award's discount.
            if ($code === null || $code->is_active) {
                // The percentage granted at award time wins over later changes to the scheme.
                $percent = max(0, min(100, $application->scholarshipDetail->awarded_percent ?? $application->scholarship->percent));
                $scholarshipCoverage = $baseFee->percentage($percent);
                $fee = $baseFee->subtractCapped($scholarshipCoverage);

                if ($scholarshipCoverage->kobo() > 0) {
                    $discountLines[] = [
                        'type' => 'scholarship',
                        'label' => $application->scholarship->name,
                        'code' => $code?->code,
                        'percent' => $percent,
                        'amount_kobo' => $scholarshipCoverage->kobo(),
                    ];
                }
            }
        }

        $discount = Money::fromKobo(0, $currency);
        if ($promoCode !== null) {
            $discount = match ($promoCode->type) {
                PromoCodeType::Percent => $fee->percentage(max(0, min(100, (int) $promoCode->value))),
                PromoCodeType::Flat => Money::fromKobo(min(max(0, (int) $promoCode->value), $fee->kobo()), $currency),
            };
        }

        $amountDue = $fee->subtractCapped($discount);

        if ($promoCode !== null && $discount->kobo() > 0) {
            $discountLines[] = [
                'type' => 'promo',
                'label' => $promoCode->label ?? $promoCode->code,
                'code' => $promoCode->code,
                'percent' => $promoCode->type === PromoCodeType::Percent ? (int) $promoCode->value : null,
                'amount_kobo' => $discount->kobo(),
            ];
        }

        return [
            'base_fee' => $baseFee,
            'scholarship_coverage' => $scholarshipCoverage,
            'fee' => $fee,
            'discount' => $discount,
            'amount_due' => $amountDue,
            'currency' => $currency,
            'discount_lines' => $discountLines,
        ];
    }
}
