<?php

declare(strict_types=1);

namespace App\Http\Resources\Applications\Payments;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment as its payer sees it. No gateway payloads, staff names or notes.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    private ?string $authorizationUrl = null;

    public function withCheckout(?string $url): static
    {
        $this->authorizationUrl = $url;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Payment $payment */
        $payment = $this->resource;
        $money = static fn (int $kobo): string => Money::fromKobo($kobo, $payment->currency)->nairaString();
        $claimed = $payment->status === PaymentStatus::AwaitingVerification;
        $cash = $payment->method === PaymentMethod::Cash;

        $data = [
            'reference' => $payment->reference,
            'application_reference' => $payment->application?->reference,
            'method' => $payment->method->value,
            'status' => $payment->status->value,
            'status_label' => match (true) {
                $claimed && $cash => 'Awaiting cash confirmation',
                $claimed => 'Awaiting transfer confirmation',
                $payment->status === PaymentStatus::Pending => 'Not yet paid',
                $payment->status === PaymentStatus::Paid => 'Confirmed',
                $cash && $payment->status === PaymentStatus::Failed => 'Cancelled',
                default => ucfirst($payment->status->value),
            },
            'message' => match (true) {
                $claimed && $cash => sprintf('Pay NGN %s in cash at our office. Our team will then confirm it.', $money($payment->amount_due_kobo)),
                $claimed => 'We will confirm your bank transfer shortly.',
                default => null,
            },
            'currency' => $payment->currency,
            'fee_kobo' => $payment->base_fee_kobo ?? $payment->fee_kobo,
            'fee' => $money($payment->base_fee_kobo ?? $payment->fee_kobo),
            'discount_kobo' => max(0, ($payment->base_fee_kobo ?? $payment->fee_kobo) - $payment->amount_due_kobo),
            'discount' => $money(max(0, ($payment->base_fee_kobo ?? $payment->fee_kobo) - $payment->amount_due_kobo)),
            'amount_kobo' => $payment->amount_due_kobo,
            'amount' => $money($payment->amount_due_kobo),
            'code' => $payment->promoCode?->code,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'created_at' => $payment->created_at?->toIso8601String(),
            'can_cancel' => $claimed && $cash,
            'receipt_available' => $payment->status === PaymentStatus::Paid,
        ];

        if ($payment->method === PaymentMethod::Transfer) {
            $data['bank'] = Setting::bankDetails();
            $data['narration'] = $payment->narration;
            $data['expires_at'] = $payment->expires_at?->toIso8601String();
            $data['seconds_remaining'] = $payment->secondsRemaining();
        }

        if ($this->authorizationUrl !== null) {
            $data['authorization_url'] = $this->authorizationUrl;
        }

        return $data;
    }
}
