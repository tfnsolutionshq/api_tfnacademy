<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Applications\TransitionApplicationStatus;
use App\Actions\Audit\RecordAuditLog;
use App\Actions\Enrolments\SyncEnrolmentFromSeats;
use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\PaymentEventType;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdmissionsPaymentConfirmedNotification;
use App\Notifications\ApplicantPaymentConfirmedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Atomically marks a payment as paid, records the PaymentEvent, converts the held seat,
 * transitions the application to paid, generates the PDF receipt, and dispatches notifications.
 */
final class MarkPaymentPaid
{
    public function __construct(
        private readonly TransitionApplicationStatus $transitionApplicationStatus,
        private readonly GeneratePaymentReceiptPdf $generateReceiptPdf,
        private readonly RecordAuditLog $auditLog,
        private readonly SyncEnrolmentFromSeats $syncEnrolment,
    ) {}

    /**
     * @param  array<string, mixed>  $gatewayPayload
     */
    public function handle(
        Payment $payment,
        ?User $actor = null,
        array $gatewayPayload = [],
        ?string $gatewayEventId = null,
        ?CarbonImmutable $paidAt = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Payment {
        $result = DB::transaction(function () use (
            $payment,
            $actor,
            $gatewayPayload,
            $gatewayEventId,
            $paidAt,
            $ipAddress,
            $userAgent,
        ): array {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->status === PaymentStatus::Paid) {
                return ['payment' => $lockedPayment, 'already_paid' => true];
            }

            if ($lockedPayment->status === PaymentStatus::Refunded) {
                throw new ConflictHttpException('Refunded payments cannot be marked as paid.');
            }

            /** @var Application $application */
            $application = Application::query()
                ->whereKey($lockedPayment->application_id)
                ->lockForUpdate()
                ->firstOrFail();

            $fromStatus = $lockedPayment->status->value;
            $resolvedPaidAt = $paidAt ?? CarbonImmutable::now('UTC');

            $updates = [
                'status' => PaymentStatus::Paid,
                'paid_at' => $resolvedPaidAt,
            ];

            if ($gatewayPayload !== []) {
                $existingPayload = is_array($lockedPayment->gateway_payload)
                    ? $lockedPayment->gateway_payload
                    : [];
                $updates['gateway_payload'] = array_merge($existingPayload, ['webhook' => $gatewayPayload]);
            }

            if ($actor !== null) {
                $updates['confirmed_by'] = $actor->id;
            }

            $lockedPayment->update($updates);

            // Money has arrived for an application that is no longer live: record it, change nothing else.
            $applicationClosed = in_array($application->status, [
                ApplicationStatus::Rejected,
                ApplicationStatus::Withdrawn,
                ApplicationStatus::Declined,
                ApplicationStatus::Expired,
            ], true);

            $duplicate = Payment::query()
                ->where('application_id', $application->id)
                ->whereKeyNot($lockedPayment->id)
                ->where('status', PaymentStatus::Paid->value)
                ->exists();

            PaymentEvent::query()->create([
                'payment_id' => $lockedPayment->id,
                'event' => PaymentEventType::Paid,
                'from_status' => $fromStatus,
                'to_status' => PaymentStatus::Paid->value,
                'gateway_event_id' => $gatewayEventId,
                'actor_id' => $actor?->id,
                'metadata' => array_filter([
                    'method' => $lockedPayment->method->value,
                    'amount_due_kobo' => $lockedPayment->amount_due_kobo,
                    'gateway_reference' => $lockedPayment->gateway_reference,
                    'narration' => $lockedPayment->narration,
                    'needs_review' => $applicationClosed ? 'application_closed' : ($duplicate ? 'duplicate_payment' : null),
                ], static fn (mixed $v): bool => $v !== null),
            ]);

            if (! $applicationClosed) {
                $seatPlaced = $this->convertSeat($lockedPayment, $application, $resolvedPaidAt);

                if (! in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)) {
                    if ($application->status !== ApplicationStatus::AwaitingPayment) {
                        $application = $this->transitionApplicationStatus->handle(
                            $application,
                            ApplicationStatus::AwaitingPayment,
                            $actor,
                            null,
                            $ipAddress,
                            $userAgent,
                        );
                    }

                    $application = $this->transitionApplicationStatus->handle(
                        $application,
                        ApplicationStatus::Paid,
                        $actor,
                        null,
                        $ipAddress,
                        $userAgent,
                    );
                }

                // Per spec §4: preferred cohort with free seats → Active (Enrolled) immediately.
                if ($seatPlaced && $application->status === ApplicationStatus::Paid) {
                    $application = $this->transitionApplicationStatus->handle(
                        $application,
                        ApplicationStatus::Enrolled,
                        $actor,
                        null,
                        $ipAddress,
                        $userAgent,
                    );
                }

                $this->syncEnrolmentSafely($application);
            }

            if ($actor !== null) {
                $this->auditLog->handle(
                    actor: $actor,
                    action: 'payment.marked_paid',
                    auditable: $lockedPayment,
                    metadata: [
                        'reference' => $lockedPayment->reference,
                        'from_status' => $fromStatus,
                        'amount_due_kobo' => $lockedPayment->amount_due_kobo,
                    ],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            }

            return ['payment' => $lockedPayment->refresh(), 'already_paid' => false];
        });

        /** @var Payment $confirmedPayment */
        $confirmedPayment = $result['payment'];

        if ($result['already_paid']) {
            return $confirmedPayment;
        }

        $confirmedPayment->loadMissing(['application.programme', 'application.cohort']);
        $this->generateReceiptPdf->handle($confirmedPayment);

        $application = $confirmedPayment->application;
        if ($application !== null) {
            $cohortLink = $application->cohort?->whatsapp_link;
            $fallbackLink = Setting::getValue('whatsapp_community_link');
            $whatsappLink = is_string($cohortLink) && trim($cohortLink) !== ''
                ? trim($cohortLink)
                : (is_string($fallbackLink) && trim($fallbackLink) !== '' ? trim($fallbackLink) : null);

            $application->notify(new ApplicantPaymentConfirmedNotification(
                $confirmedPayment,
                $application,
                $whatsappLink,
            ));

            $admissionsEmail = Setting::getValue('contact_email');
            $targetEmail = is_string($admissionsEmail) && trim($admissionsEmail) !== ''
                ? trim($admissionsEmail)
                : (string) config('mail.from.address', 'info@tfnacademy.ng');

            if ($targetEmail !== '') {
                Notification::route('mail', $targetEmail)
                    ->notify(new AdmissionsPaymentConfirmedNotification($confirmedPayment, $application));
            }
        }

        return $confirmedPayment->refresh();
    }

    private function convertSeat(
        Payment $payment,
        Application $application,
        CarbonImmutable $convertedAt,
    ): bool {
        $reservation = SeatReservation::query()
            ->where('payment_id', $payment->id)
            ->where('status', SeatReservationStatus::Held)
            ->lockForUpdate()
            ->first();

        if ($reservation === null) {
            $reservation = SeatReservation::query()
                ->where('application_id', $application->id)
                ->where('status', SeatReservationStatus::Held)
                ->lockForUpdate()
                ->first();
        }

        if ($reservation !== null) {
            /** @var Cohort $cohort */
            $cohort = Cohort::query()
                ->whereKey($reservation->cohort_id)
                ->lockForUpdate()
                ->firstOrFail();

            $cohort->seats_reserved = max(0, $cohort->seats_reserved - 1);
            $cohort->seats_taken += 1;
            $cohort->save();

            $reservation->update([
                'payment_id' => $payment->id,
                'status' => SeatReservationStatus::Converted,
                'converted_at' => $convertedAt,
            ]);

            return true;
        }

        if ($application->cohort_id === null) {
            return false;
        }

        $alreadyConverted = SeatReservation::query()
            ->where('application_id', $application->id)
            ->where('cohort_id', $application->cohort_id)
            ->where('status', SeatReservationStatus::Converted)
            ->exists();

        if ($alreadyConverted) {
            return true;
        }

        /** @var Cohort $cohort */
        $cohort = Cohort::query()
            ->whereKey($application->cohort_id)
            ->lockForUpdate()
            ->firstOrFail();

        // The hold is gone and the cohort filled or closed: the applicant joins the allocation queue (spec §4).
        if ($cohort->status !== CohortStatus::Open || $cohort->seats_available <= 0) {
            $application->update(['cohort_id' => null]);
            $application->unsetRelation('cohort');

            return false;
        }

        $cohort->seats_taken += 1;
        $cohort->save();

        SeatReservation::query()->create([
            'cohort_id' => $cohort->id,
            'application_id' => $application->id,
            'payment_id' => $payment->id,
            'status' => SeatReservationStatus::Converted,
            'converted_at' => $convertedAt,
        ]);

        return true;
    }

    /**
     * The seat observer does not fire when someone is queued without a seat. A failure here must not undo a payment.
     */
    private function syncEnrolmentSafely(Application $application): void
    {
        try {
            DB::transaction(fn () => $this->syncEnrolment->handle($application->refresh()));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
