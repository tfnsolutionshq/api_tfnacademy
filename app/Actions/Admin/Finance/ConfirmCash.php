<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Actions\Admin\Admissions\CreateStudentUser;
use App\Actions\Payments\MarkPaymentPaid;
use App\Enums\ApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Confirms cash an applicant declared, keeping the claim's amount and discount code.
 */
final class ConfirmCash
{
    public function __construct(
        private readonly MarkPaymentPaid $markPaid,
        private readonly CreateStudentUser $createStudentUser,
    ) {}

    public function handle(User $actor, Payment $payment, ?int $amountKobo = null, ?string $note = null, ?string $collectedBy = null): Payment
    {
        if ($payment->method !== PaymentMethod::Cash) {
            throw new UnprocessableEntityHttpException('Only cash payments can be confirmed here.');
        }

        if ($payment->status === PaymentStatus::Paid) {
            return $payment;
        }

        if ($payment->status !== PaymentStatus::AwaitingVerification) {
            throw new ConflictHttpException('This payment can no longer be confirmed.');
        }

        if ($amountKobo !== null && $amountKobo !== $payment->amount_due_kobo) {
            throw ValidationException::withMessages([
                'amount' => ['The amount received does not match NGN '.Money::fromKobo($payment->amount_due_kobo)->nairaString().'.'],
            ]);
        }

        $application = $payment->application()->first();

        if ($application === null || in_array($application->status, [
            ApplicationStatus::Paid, ApplicationStatus::Enrolled, ApplicationStatus::Rejected,
            ApplicationStatus::Withdrawn, ApplicationStatus::Declined, ApplicationStatus::Expired,
        ], true)) {
            throw new ConflictHttpException('This application is closed or already paid.');
        }

        // Locked and idempotent inside; also writes the audit record for this actor.
        $confirmed = $this->markPaid->handle(payment: $payment, actor: $actor, ipAddress: request()->ip(), userAgent: request()->userAgent());
        $confirmed->update(['collected_by' => $collectedBy ?? $actor->id, 'note' => $note]);
        $confirmed->loadMissing('application');

        if ($confirmed->application !== null) {
            $this->createStudentUser->handle($confirmed->application);
        }

        return $confirmed;
    }
}
