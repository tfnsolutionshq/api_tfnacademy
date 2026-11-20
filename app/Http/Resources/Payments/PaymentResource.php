<?php

declare(strict_types=1);

namespace App\Http\Resources\Payments;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public-safe payment representation. Never exposes gateway_payload, receipt_path, or applicant PII.
 *
 * @property Payment|array{payment: Payment, authorization_url?: string|null} $resource
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if (is_array($this->resource)) {
            /** @var Payment $payment */
            $payment = $this->resource['payment'];
            $authorizationUrl = $this->resource['authorization_url'] ?? null;
        } else {
            $payment = $this->resource;
            $authorizationUrl = null;
        }

        $feeMoney = Money::fromKobo($payment->fee_kobo, $payment->currency);
        $discountMoney = Money::fromKobo($payment->discount_kobo, $payment->currency);
        $dueMoney = Money::fromKobo($payment->amount_due_kobo, $payment->currency);

        $data = [
            'reference' => $payment->reference,
            'application_reference' => $payment->application?->reference,
            'method' => $payment->method->value,
            'status' => $payment->status->value,
            'currency' => $payment->currency,
            'fee_kobo' => $feeMoney->kobo(),
            'fee' => $feeMoney->format(),
            'discount_kobo' => $discountMoney->kobo(),
            'discount' => $discountMoney->format(),
            'amount_due_kobo' => $dueMoney->kobo(),
            'amount_due' => $dueMoney->format(),
            'promo_code' => $payment->promoCode !== null ? [
                'code' => $payment->promoCode->code,
                'type' => $payment->promoCode->type->value,
                'value' => $payment->promoCode->value,
                'label' => $payment->promoCode->label,
            ] : null,
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];

        if ($payment->method === PaymentMethod::Transfer) {
            $data['bank'] = Setting::bankDetails();
            $data['narration'] = $payment->narration;
            $data['expires_at'] = $payment->expires_at?->toIso8601String();
            $data['seconds_remaining'] = $payment->secondsRemaining();
        } else {
            $data['gateway'] = $payment->gateway;
            $data['gateway_reference'] = $payment->gateway_reference;

            if ($authorizationUrl !== null) {
                $data['authorization_url'] = $authorizationUrl;
            }
        }

        return $data;
    }
}
