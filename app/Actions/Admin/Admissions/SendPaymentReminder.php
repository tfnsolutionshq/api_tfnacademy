<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ApplicationStatus;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentWindowReminderNotification;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Sends a payment-window reminder to an applicant. Rate-limited to once per 10 minutes per application.
 */
final class SendPaymentReminder
{
    private const COOLDOWN_MINUTES = 10;

    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Application $application): void
    {
        if ($application->status !== ApplicationStatus::AwaitingPayment) {
            throw new UnprocessableEntityHttpException('Only applications awaiting payment can be reminded.');
        }

        $cacheKey = "admin_remind:{$application->id}";

        if (! Cache::add($cacheKey, 1, now()->addMinutes(self::COOLDOWN_MINUTES))) {
            throw new TooManyRequestsHttpException(self::COOLDOWN_MINUTES * 60, 'A reminder was sent recently. Please wait before sending another.');
        }

        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('application_id', $application->id)
            ->where('status', PaymentStatus::Pending->value)
            ->latest()
            ->first();

        if ($payment === null) {
            throw new ConflictHttpException('No pending payment found for this application.');
        }

        $application->loadMissing('programme');
        $application->notify(new PaymentWindowReminderNotification($payment, $application));

        $this->audit->record(
            actor: $actor,
            action: 'admissions.reminder_sent',
            target: $application,
            metadata: ['payment_id' => $payment->id],
            text: "Sent payment reminder to {$application->name}",
        );
    }
}
