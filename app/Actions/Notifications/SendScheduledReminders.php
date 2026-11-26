<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\CohortStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\TemplateKey;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\NotificationTemplate;
use App\Models\Payment;
use App\Notifications\PaymentWindowReminderNotification;
use App\Notifications\SessionReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Time-based reminders. Each is claimed in the database first, so it is sent at most once.
 */
final class SendScheduledReminders
{
    public const SESSION_HOURS_AHEAD = 24;

    public const PAYMENT_MINUTES_AHEAD = 10;

    public function sessions(): int
    {
        if (! NotificationTemplate::forKey(TemplateKey::SessionReminder)->automatic_enabled) {
            return 0;
        }

        $now = CarbonImmutable::now('UTC');
        $sent = 0;

        $sessions = ClassSession::query()
            ->with('cohort')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addHours(self::SESSION_HOURS_AHEAD))
            ->whereHas('cohort', static fn ($cohort) => $cohort->whereIn('status', [CohortStatus::Open->value, CohortStatus::Running->value]))
            ->get();

        foreach ($sessions as $session) {
            $enrolments = Enrolment::query()
                ->with('application')
                ->where('cohort_id', $session->cohort_id)
                ->where('status', EnrolmentStatus::Active->value)
                ->get();

            foreach ($enrolments as $enrolment) {
                // A moved session is reminded again at its new time.
                if (! $this->claim("session:{$session->id}:{$session->starts_at->timestamp}:{$enrolment->id}")) {
                    continue;
                }

                $enrolment->application?->notify(new SessionReminderNotification($enrolment->application, $session));
                $sent++;
            }
        }

        return $sent;
    }

    public function payments(): int
    {
        if (! NotificationTemplate::forKey(TemplateKey::PaymentExpiring)->automatic_enabled) {
            return 0;
        }

        $now = CarbonImmutable::now('UTC');
        $sent = 0;

        $payments = Payment::query()
            ->with('application')
            ->where('status', PaymentStatus::Pending->value)
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $now->addMinutes(self::PAYMENT_MINUTES_AHEAD))
            ->get();

        foreach ($payments as $payment) {
            if ($payment->application === null || ! $this->claim("payment:{$payment->id}")) {
                continue;
            }

            $payment->application->notify(new PaymentWindowReminderNotification($payment, $payment->application));
            $sent++;
        }

        return $sent;
    }

    private function claim(string $key): bool
    {
        return DB::table('reminder_claims')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'claim_key' => $key,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
