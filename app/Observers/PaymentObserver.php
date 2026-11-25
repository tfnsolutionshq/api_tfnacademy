<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\PromoRedemption;
use Illuminate\Validation\ValidationException;

/**
 * Keeps discount code usage in step with payment status, whichever path changes it:
 * a failed or expired payment gives its campaign code use back, a revived or paid one takes it again,
 * and a paid scholarship application marks its single-use code as used.
 */
final class PaymentObserver
{
    public function created(Payment $payment): void
    {
        if ($payment->status === PaymentStatus::Paid) {
            $this->markScholarshipCodeUsed($payment);
        }
    }

    public function updated(Payment $payment): void
    {
        if (! $payment->wasChanged('status')) {
            return;
        }

        match ($payment->status) {
            PaymentStatus::Failed, PaymentStatus::Expired => $this->release($payment),
            PaymentStatus::Pending => $this->reclaim($payment, enforceLimit: true),
            PaymentStatus::AwaitingVerification => $this->reclaim($payment, enforceLimit: false),
            PaymentStatus::Paid => $this->paid($payment),
            default => null,
        };
    }

    private function paid(Payment $payment): void
    {
        // Money already received is always recorded, even if the code has since filled up.
        $this->reclaim($payment, enforceLimit: false);
        $this->markScholarshipCodeUsed($payment);
    }

    private function release(Payment $payment): void
    {
        $redemption = PromoRedemption::query()->where('payment_id', $payment->id)->whereNull('released_at')->first();

        if ($redemption === null) {
            return;
        }

        $code = PromoCode::withTrashed()->whereKey($redemption->promo_code_id)->lockForUpdate()->first();

        if ($code !== null && $code->redemptions_count > 0) {
            $code->decrement('redemptions_count');
        }

        $redemption->update(['released_at' => now('UTC')]);
    }

    /**
     * Throwing here rolls back the surrounding transaction (e.g. renewing an expired transfer).
     */
    private function reclaim(Payment $payment, bool $enforceLimit): void
    {
        $redemption = PromoRedemption::query()->where('payment_id', $payment->id)->whereNotNull('released_at')->first();

        if ($redemption === null) {
            return;
        }

        $code = PromoCode::withTrashed()->whereKey($redemption->promo_code_id)->lockForUpdate()->first();

        if ($code !== null) {
            if ($enforceLimit && $code->max_redemptions !== null && $code->redemptions_count >= $code->max_redemptions) {
                throw ValidationException::withMessages([
                    'promo_code' => ['That discount code has now been used up. Start a new payment without it.'],
                ]);
            }

            $code->increment('redemptions_count');
        }

        $redemption->update(['released_at' => null]);
    }

    private function markScholarshipCodeUsed(Payment $payment): void
    {
        PromoCode::query()
            ->where('kind', PromoCode::KIND_SCHOLARSHIP)
            ->where('application_id', $payment->application_id)
            ->where('is_active', true)
            ->where('redemptions_count', 0)
            ->get()
            ->each(static fn (PromoCode $code) => $code->update(['redemptions_count' => 1]));
    }
}
