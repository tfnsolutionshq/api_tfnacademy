<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Enrolments\SyncEnrolmentFromSeats;
use App\Actions\Payments\CalculateFee;
use App\Actions\Payments\GeneratePaymentReceiptPdf;
use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\SeatReservation;
use App\Models\User;
use App\Notifications\ApplicantPaymentConfirmedNotification;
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
    ) {}

    public function handle(
        User $actor,
        Application $application,
        int $amountKobo,
        ?string $note = null,
    ): Payment {
        if (in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)) {
            throw new ConflictHttpException('This application has already been paid.');
        }

        if ($application->status === ApplicationStatus::Declined) {
            throw new UnprocessableEntityHttpException('Cannot record payment for a declined application.');
        }

        $feeData = $this->calculateFee->handle($application);
        $expectedKobo = $feeData['amount_due']->kobo();

        if ($amountKobo !== $expectedKobo) {
            throw new UnprocessableEntityHttpException(sprintf(
                'Amount (%d kobo) does not match the balance due (%d kobo).',
                $amountKobo,
                $expectedKobo,
            ));
        }

        $payment = DB::transaction(function () use ($actor, $application, $amountKobo, $note, $feeData): Payment {
            $payment = Payment::query()->create([
                'reference' => 'CASH-'.strtoupper(Str::random(8)),
                'application_id' => $application->id,
                'method' => PaymentMethod::Cash,
                'status' => PaymentStatus::Paid,
                'fee_kobo' => $feeData['fee']->kobo(),
                'discount_kobo' => $feeData['discount']->kobo(),
                'amount_due_kobo' => $amountKobo,
                'currency' => $feeData['currency'],
                'paid_at' => CarbonImmutable::now('UTC'),
                'confirmed_by' => $actor->id,
                'collected_by' => $actor->id,
                'note' => $note,
            ]);

            [$application, $convertedCohort] = $this->placeApplicant($application, $payment);

            if (! in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)) {
                $application->update(['status' => ApplicationStatus::Paid]);
            }

            $this->sync->handle($application->refresh());

            $this->audit->record(
                actor: $actor,
                action: 'payments.cash_recorded',
                target: $payment,
                metadata: [
                    'reference' => $payment->reference,
                    'amount_kobo' => $amountKobo,
                    'application_id' => $application->id,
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

    /**
     * @return array{0: Application, 1: Cohort|null}
     */
    private function placeApplicant(Application $application, Payment $payment): array
    {
        if ($application->cohort_id === null) {
            return [$application, null];
        }

        /** @var Cohort $cohort */
        $cohort = Cohort::query()->whereKey($application->cohort_id)->lockForUpdate()->firstOrFail();

        if ($cohort->status !== CohortStatus::Open || $cohort->seats_available <= 0) {
            // No space or not open: join allocation queue.
            $application->update(['cohort_id' => null]);

            return [$application->refresh(), null];
        }

        $alreadyConverted = SeatReservation::query()
            ->where('application_id', $application->id)
            ->where('cohort_id', $cohort->id)
            ->where('status', SeatReservationStatus::Converted)
            ->exists();

        if (! $alreadyConverted) {
            $cohort->seats_taken += 1;
            $cohort->save();

            SeatReservation::query()->create([
                'cohort_id' => $cohort->id,
                'application_id' => $application->id,
                'payment_id' => $payment->id,
                'status' => SeatReservationStatus::Converted,
                'converted_at' => CarbonImmutable::now('UTC'),
            ]);
        }

        $application->update(['status' => ApplicationStatus::Enrolled]);

        return [$application->refresh(), $cohort];
    }
}
