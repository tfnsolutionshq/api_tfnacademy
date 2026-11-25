<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Application;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\PromoRedemption;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transactionally locks a promo code, enforces validity dates and max redemptions,
 * increments the redemption counter, and records the PromoRedemption row.
 */
final class RedeemPromoCode
{
    public function handle(
        PromoCode $promoCode,
        Payment $payment,
        Application $application,
        int $discountKobo,
    ): PromoRedemption {
        return DB::transaction(function () use ($promoCode, $payment, $application, $discountKobo): PromoRedemption {
            /** @var PromoCode $locked */
            $locked = PromoCode::query()
                ->whereKey($promoCode->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = CarbonImmutable::now('UTC');

            // Scholarship codes are never redeemed as a second discount.
            if ($locked->isScholarship() || ! $locked->isValidAt($now)) {
                throw ValidationException::withMessages([
                    'promo_code' => ["That code isn't valid or has expired."],
                ]);
            }

            $locked->increment('redemptions_count');

            return PromoRedemption::query()->create([
                'promo_code_id' => $locked->id,
                'payment_id' => $payment->id,
                'application_id' => $application->id,
                'discount_kobo' => max(0, $discountKobo),
                'redeemed_at' => $now,
            ]);
        });
    }
}
