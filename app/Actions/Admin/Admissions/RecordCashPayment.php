<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Enrolments\SyncEnrolmentFromSeats;
use App\Actions\Payments\CalculateFee;
use App\Actions\Payments\ExpirePayment;
use App\Actions\Payments\GeneratePaymentReceiptPdf;
use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\CohortStatus;
use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SeatReservation;
use App\Models\User;
use App\Notifications\ApplicantPaymentConfirmedNotification;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Records a cash payment collected in-person. Idempotent: a second call on the same application
 * returns if already paid. Transitions the application to Paid; if the cohort is open with seats
 * the applicant is placed immediately (Enrolled), otherwise they join the allocation queue.
 */
final class RecordCashPayment
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly CalculateFee $calculateFee,
        private readonly GeneratePaymentReceiptPdf $generateReceiptPdf,
        private readonly SyncEnrolmentFromSeats $sync,
        private readonly CreateStudentUser $createStudentUser,
        private readonly ExpirePayment $expirePayment,
    ) {}

    public function handle(
        User $actor,
        Application $application,
        int $amountKobo,
        ?string $note = null,
        ?string $collectedBy = null,
    ): Payment {
        $payment = DB::transaction(function () use ($actor, $application, $amountKobo, $note, $collectedBy): Payment {
            // Locked so two submissions cannot both record cash.
            $application = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $this->assertPayable($application);

            $feeData = $this->calculateFee->handle($application);
            $expectedKobo = $feeData['amount_due']->kobo();

            if ($amountKobo !== $expectedKobo) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Amount (NGN %s) does not match the balance due (NGN %s).',
                    Money::fromKobo($amountKobo)->nairaString(),
                    Money::fromKobo($expectedKobo)->nairaString(),
                ));
            }

            $payment = Payment::query()->create([
                'reference' => 'CASH-'.strtoupper(Str::random(8)),
                'application_id' => $application->id,
                'method' => PaymentMethod::Cash,
                'status' => PaymentStatus::Paid,
                'fee_kobo' => $feeData['fee']->kobo(),
                'discount_kobo' => $feeData['discount']->kobo(),
                'amount_due_kobo' => $amountKobo,
                'base_fee_kobo' => $feeData['base_fee']->kobo(),
                'discount_lines' => $feeData['discount_lines'],
                'currency' => $feeData['currency'],
                'paid_at' => CarbonImmutable::now('UTC'),
                'confirmed_by' => $actor->id,
                'collected_by' => $collectedBy ?? $actor->id,
                'note' => $note,
            ]);

            PaymentEvent::query()->create([
                'payment_id' => $payment->id,
                'event' => PaymentEventType::Paid,
                'from_status' => null,
                'to_status' => PaymentStatus::Paid->value,
                'actor_id' => $actor->id,
                'metadata' => ['method' => PaymentMethod::Cash->value, 'amount_due_kobo' => $amountKobo],
            ]);

            $application = $this->placeApplicant($application, $payment);

            // Close unpaid checkout attempts (the student's own hold was already taken over above).
            Payment::query()
                ->where('application_id', $application->id)
                ->where('status', PaymentStatus::Pending->value)
                ->get()
                ->each(fn (Payment $pending) => $this->expirePayment->handle($pending));

            $this->sync->handle($application->refresh());

            $this->audit->record(
                actor: $actor,
                action: 'payments.cash_recorded',
                target: $payment,
                metadata: [
                    'reference' => $payment->reference,
                    'amount_kobo' => $amountKobo,
                    'application_id' => $application->id,
                    'collected_by' => $payment->collected_by,
                ],
                text: "Recorded cash payment for {$application->name}",
            );

            return $payment;
        });

        $payment->loadMissing(['application.programme', 'application.cohort']);
        $this->generateReceiptPdf->handle($payment);
        $this->createStudentUser->handle($payment->application);

        $app = $payment->application;
        if ($app !== null) {
            $whatsapp = $app->cohort?->whatsapp_link;
            $app->notify(new ApplicantPaymentConfirmedNotification($payment, $app, $whatsapp));
        }

        return $payment->refresh();
    }

    private function assertPayable(Application $application): void
    {
        if (in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)) {
            throw new ConflictHttpException('This application has already been paid.');
        }

        if (in_array($application->status, [ApplicationStatus::Declined, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn], true)) {
            throw new UnprocessableEntityHttpException('Cannot record payment for a closed application.');
        }

        if ($application->type === ApplicationType::Scholarship
            && ! in_array($application->status, [ApplicationStatus::Awarded, ApplicationStatus::AwaitingPayment], true)) {
            throw new UnprocessableEntityHttpException('A scholarship application can only be paid after the award.');
        }

        if (Payment::query()->where('application_id', $application->id)
            ->where('status', PaymentStatus::AwaitingVerification->value)->exists()) {
            throw new ConflictHttpException('A bank transfer is awaiting confirmation. Confirm it before recording cash.');
        }
    }

    private function placeApplicant(Application $application, Payment $payment): Application
    {
        // A seat the student already holds is theirs, whatever the cohort's free count says.
        $hold = SeatReservation::query()
            ->where('application_id', $application->id)
            ->where('status', SeatReservationStatus::Held)
            ->lockForUpdate()
            ->first();

        if ($hold !== null) {
            $cohort = Cohort::query()->whereKey($hold->cohort_id)->lockForUpdate()->firstOrFail();
            $cohort->seats_reserved = max(0, $cohort->seats_reserved - 1);
            $cohort->seats_taken += 1;
            $cohort->save();

            $hold->update([
                'payment_id' => $payment->id,
                'status' => SeatReservationStatus::Converted,
                'converted_at' => CarbonImmutable::now('UTC'),
            ]);

            $application->update(['cohort_id' => $cohort->id, 'status' => ApplicationStatus::Enrolled]);

            return $application->refresh();
        }

        $cohort = $application->cohort_id !== null
            ? Cohort::query()->whereKey($application->cohort_id)->lockForUpdate()->first()
            : null;

        if ($cohort === null || $cohort->status !== CohortStatus::Open || $cohort->seats_available <= 0) {
            // No space or not open: join the allocation queue.
            $application->update(['cohort_id' => null, 'status' => ApplicationStatus::Paid]);

            return $application->refresh();
        }

        $cohort->seats_taken += 1;
        $cohort->save();

        SeatReservation::query()->create([
            'cohort_id' => $cohort->id,
            'application_id' => $application->id,
            'payment_id' => $payment->id,
            'status' => SeatReservationStatus::Converted,
            'converted_at' => CarbonImmutable::now('UTC'),
        ]);

        $application->update(['status' => ApplicationStatus::Enrolled]);

        return $application->refresh();
    }
}
