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
 * Finance confirms a bank transfer after checking the amount and narration. Repeating it returns the paid payment.
 * An expired window can still be confirmed (the money arrived late); seat placement follows spec section 4.
 */
final class ConfirmTransfer
{
    public function __construct(
        private readonly MarkPaymentPaid $markPaid,
        private readonly CreateStudentUser $createStudentUser,
    ) {}

    public function handle(User $actor, Payment $payment, ?int $amountKobo = null, ?string $narration = null): Payment
    {
        if ($payment->method !== PaymentMethod::Transfer) {
            throw new UnprocessableEntityHttpException('Only bank transfer payments can be confirmed.');
        }

        if ($payment->status === PaymentStatus::Paid) {
            return $payment;
        }

        if (! in_array($payment->status, [PaymentStatus::AwaitingVerification, PaymentStatus::Pending, PaymentStatus::Expired], true)) {
            throw new ConflictHttpException('This payment can no longer be confirmed.');
        }

        $this->assertMatches($payment, $amountKobo, $narration);
        $this->assertApplicationCanBePaid($payment);

        // Locked and idempotent inside; also writes the audit record for this actor.
        $confirmed = $this->markPaid->handle(
            payment: $payment,
            actor: $actor,
            ipAddress: request()->ip(),
            userAgent: request()->userAgent(),
        );

        $confirmed->loadMissing('application');

        if ($confirmed->application !== null) {
            $this->createStudentUser->handle($confirmed->application);
        }

        return $confirmed;
    }

    private function assertMatches(Payment $payment, ?int $amountKobo, ?string $narration): void
    {
        if ($amountKobo !== null && $amountKobo !== $payment->amount_due_kobo) {
            throw ValidationException::withMessages([
                'amount' => ['The amount received does not match NGN '.Money::fromKobo($payment->amount_due_kobo)->nairaString().'.'],
            ]);
        }

        if ($narration !== null && strcasecmp(trim($narration), (string) $payment->narration) !== 0) {
            throw ValidationException::withMessages(['narration' => ['The narration does not match this payment.']]);
        }
    }

    private function assertApplicationCanBePaid(Payment $payment): void
    {
        $application = $payment->application()->first();

        if ($application === null) {
            throw new ConflictHttpException('The application for this payment no longer exists.');
        }

        if (in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)) {
            throw new ConflictHttpException('This application has already been paid.');
        }

        if (in_array($application->status, [ApplicationStatus::Rejected, ApplicationStatus::Withdrawn, ApplicationStatus::Declined, ApplicationStatus::Expired], true)) {
            throw new ConflictHttpException('This application is closed.');
        }
    }
}
