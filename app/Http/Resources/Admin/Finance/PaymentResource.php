<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Resources\Admin\AdminResource;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Admin view of a payment. Never includes the gateway payload or the receipt's storage path.
 *
 * @mixin Payment
 */
class PaymentResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $application = $this->application;
        $currency = $this->currency;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'status_label' => match ($this->status) {
                PaymentStatus::Paid => 'Confirmed',
                PaymentStatus::AwaitingVerification => 'Awaiting confirmation',
                PaymentStatus::Pending => 'Awaiting payment',
                PaymentStatus::Failed => 'Failed',
                PaymentStatus::Expired => 'Expired',
                PaymentStatus::Refunded => 'Refunded',
            },
            'method' => $this->method->value,
            'method_label' => match ($this->method) {
                PaymentMethod::Online => 'Online',
                PaymentMethod::Transfer => 'Bank transfer',
                PaymentMethod::Cash => 'Cash',
                PaymentMethod::ScholarshipFull => 'Scholarship (full)',
            },
            'application_id' => $this->application_id,
            'application_reference' => $application?->reference,
            'student_name' => $application?->name,
            'student_email' => $application?->email,
            'programme_id' => $application?->programme_id,
            'programme_name' => $application?->programme?->name,
            'cohort_id' => $application?->cohort_id,
            'cohort_name' => $application?->cohort?->name,
            // Null for payments made before order snapshots were stored.
            'base_fee_kobo' => null,
            'base_fee' => null,
            ...($this->base_fee_kobo !== null ? $this->money('base_fee', $this->base_fee_kobo, $currency) : []),
            ...$this->money('fee', $this->fee_kobo, $currency),
            ...$this->money('discount', $this->discount_kobo, $currency),
            ...$this->money('amount_due', $this->amount_due_kobo, $currency),
            'discount_lines' => array_map(fn (array $line): array => [
                'type' => $line['type'],
                'label' => $line['label'],
                'code' => $line['code'],
                'percent' => $line['percent'],
                ...$this->money('amount', $line['amount_kobo'], $currency),
            ], $this->discount_lines ?? []),
            'code' => $this->promoCode?->code,
            'narration' => $this->narration,
            'gateway' => $this->gateway,
            'gateway_reference' => $this->gateway_reference,
            'expires_at' => $this->iso($this->expires_at),
            'paid_at' => $this->iso($this->paid_at),
            'confirmed_by' => $this->confirmedBy?->name,
            'collected_by' => $this->collectedBy?->name,
            'note' => $this->note,
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
