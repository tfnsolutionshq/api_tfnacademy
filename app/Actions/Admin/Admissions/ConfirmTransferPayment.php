<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Payments\MarkPaymentPaid;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\Payment;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Finance officer confirms a bank transfer after checking amount and narration reference.
 * Delegates to MarkPaymentPaid (which handles seat conversion, status transitions, receipt and notifications).
 */
final class ConfirmTransferPayment
{
    public function __construct(
        private readonly MarkPaymentPaid $markPaid,
        private readonly CreateStudentUser $createStudentUser,
    ) {}

    public function handle(User $actor, Application $application): Payment
    {
        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('application_id', $application->id)
            ->where('method', PaymentMethod::Transfer->value)
            ->whereIn('status', [PaymentStatus::AwaitingVerification->value, PaymentStatus::Pending->value])
            ->latest()
            ->first();

        if ($payment === null) {
            throw new ConflictHttpException('No transfer payment awaiting confirmation was found for this application.');
        }

        if (in_array($application->status->value, ['paid', 'enrolled'], true)) {
            throw new ConflictHttpException('This application has already been paid.');
        }

        if (! in_array($payment->method, [PaymentMethod::Transfer], true)) {
            throw new UnprocessableEntityHttpException('Only bank transfer payments can be confirmed here.');
        }

        $confirmed = $this->markPaid->handle($payment, $actor);

        // Student user creation outside of MarkPaymentPaid transaction.
        $confirmed->loadMissing('application');
        if ($confirmed->application !== null) {
            $this->createStudentUser->handle($confirmed->application);
        }

        return $confirmed;
    }
}
