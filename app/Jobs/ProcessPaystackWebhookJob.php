<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Payments\MarkPaymentPaid;
use App\Actions\Payments\ReleaseSeat;
use App\Enums\PaymentEventType;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SeatReservation;
use App\Services\Payments\GatewayWebhookEvent;
use App\Services\Payments\PaymentGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Processes verified Paystack webhook events asynchronously and idempotently.
 */
final class ProcessPaystackWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $payload,
    ) {}

    public function handle(
        PaymentGateway $gateway,
        MarkPaymentPaid $markPaymentPaid,
        ReleaseSeat $releaseSeat,
    ): void {
        $event = $gateway->parseWebhookEvent($this->payload);

        $key = $event->dedupeKey();

        if ($key !== null && PaymentEvent::query()->where('gateway_event_id', $key)->exists()) {
            return;
        }

        $payment = $this->findPayment($event->gatewayReference, $event->paymentReference);
        if ($payment === null) {
            return;
        }

        if ($event->eventType === 'charge.success') {
            if ($event->amountKobo === null || $event->amountKobo < $payment->amount_due_kobo) {
                $this->recordAttempt($payment, $event, 'amount_mismatch');

                return;
            }

            if ($event->currency !== null && strtoupper($event->currency) !== strtoupper($payment->currency)) {
                $this->recordAttempt($payment, $event, 'currency_mismatch');

                return;
            }

            $markPaymentPaid->handle(
                payment: $payment,
                gatewayPayload: $this->payload,
                gatewayEventId: $key,
                paidAt: $event->paidAt,
            );

            return;
        }

        if ($event->eventType === 'charge.failed') {
            DB::transaction(function () use ($payment, $event, $releaseSeat, $key): void {
                /** @var Payment $locked */
                $locked = Payment::query()
                    ->whereKey($payment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($key !== null && PaymentEvent::query()->where('gateway_event_id', $key)->exists()) {
                    return;
                }

                if ($locked->status !== PaymentStatus::Pending) {
                    $this->recordAttempt($locked, $event, null);

                    return;
                }

                $locked->update([
                    'status' => PaymentStatus::Failed,
                    'gateway_payload' => array_merge(
                        is_array($locked->gateway_payload) ? $locked->gateway_payload : [],
                        ['webhook' => $this->payload],
                    ),
                ]);

                PaymentEvent::query()->create([
                    'payment_id' => $locked->id,
                    'event' => PaymentEventType::Failed,
                    'from_status' => PaymentStatus::Pending->value,
                    'to_status' => PaymentStatus::Failed->value,
                    'gateway_event_id' => $key,
                    'metadata' => [
                        'event_type' => $event->eventType,
                        'gateway_reference' => $event->gatewayReference,
                    ],
                ]);

                $reservations = SeatReservation::query()
                    ->where('payment_id', $locked->id)
                    ->where('status', SeatReservationStatus::Held)
                    ->get();

                foreach ($reservations as $reservation) {
                    $releaseSeat->handle($reservation);
                }
            });

            return;
        }

        if ($key !== null) {
            $this->recordAttempt($payment, $event, null);
        }
    }

    /**
     * Stores a gateway event that did not change the payment, so failed attempts stay visible to finance.
     */
    private function recordAttempt(Payment $payment, GatewayWebhookEvent $event, ?string $needsReview): void
    {
        $key = $event->dedupeKey();

        // A rejected success must not block a later, valid success carrying the same id.
        if ($key !== null && $needsReview !== null) {
            $key = substr('rejected:'.$key, 0, 120);
        }

        if ($key !== null && PaymentEvent::query()->where('gateway_event_id', $key)->exists()) {
            return;
        }

        PaymentEvent::query()->create([
            'payment_id' => $payment->id,
            'event' => PaymentEventType::WebhookReceived,
            'from_status' => $payment->status->value,
            'to_status' => $payment->status->value,
            'gateway_event_id' => $key,
            'metadata' => array_filter([
                'event_type' => $event->eventType,
                'gateway_reference' => $event->gatewayReference,
                'amount_kobo' => $event->amountKobo,
                'needs_review' => $needsReview,
            ], static fn (mixed $v): bool => $v !== null),
        ]);
    }

    private function findPayment(?string $gatewayReference, ?string $paymentReference): ?Payment
    {
        if ($gatewayReference !== null && $gatewayReference !== '') {
            $byGatewayRef = Payment::query()
                ->where('gateway_reference', $gatewayReference)
                ->first();

            if ($byGatewayRef !== null) {
                return $byGatewayRef;
            }
        }

        if ($paymentReference !== null && $paymentReference !== '') {
            return Payment::query()
                ->where('reference', strtoupper(trim($paymentReference)))
                ->first();
        }

        return null;
    }
}
