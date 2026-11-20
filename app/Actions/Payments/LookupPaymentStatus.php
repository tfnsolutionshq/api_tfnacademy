<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Payment;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Safely looks up a payment by reference combined with applicant email and/or verification token.
 */
final class LookupPaymentStatus
{
    public function handle(string $reference, ?string $email = null, ?string $token = null): Payment
    {
        $normalizedRef = strtoupper(trim($reference));

        $payment = Payment::query()
            ->with(['application.programme', 'application.cohort', 'promoCode'])
            ->where('reference', $normalizedRef)
            ->first();

        if ($payment === null || $payment->application === null) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        $hasEmail = $email !== null && trim($email) !== '';
        $hasToken = $token !== null && trim($token) !== '';

        if (! $hasEmail && ! $hasToken) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        if ($hasEmail && ! $payment->application->matchesEmail($email)) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        if ($hasToken && ! $payment->application->verifyStatusToken(trim($token))) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        return $payment;
    }
}
