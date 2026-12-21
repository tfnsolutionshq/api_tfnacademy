<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The editable message templates (admin spec section 12) with their placeholders and default wording.
 * A body line that is only a link placeholder becomes a button in email. A line whose placeholder has no value
 * is left out.
 */
enum TemplateKey: string
{
    case Welcome = 'welcome';
    case PaymentReceipt = 'payment_receipt';
    case CohortAllocated = 'cohort_allocated';
    case SessionReminder = 'session_reminder';
    case AssignmentDue = 'assignment_due';
    case CertificateIssued = 'certificate_issued';
    case PaymentExpiring = 'payment_expiring';

    public function label(): string
    {
        return match ($this) {
            self::Welcome => 'Welcome and login details',
            self::PaymentReceipt => 'Payment receipt',
            self::CohortAllocated => 'Cohort allocation confirmed',
            self::SessionReminder => 'Session reminder',
            self::AssignmentDue => 'Assignment due soon',
            self::CertificateIssued => 'Certificate issued',
            self::PaymentExpiring => 'Payment window expiring',
        };
    }

    /**
     * @return list<string>
     */
    public function placeholders(): array
    {
        return match ($this) {
            self::Welcome => ['first_name', 'programme', 'set_password_link', 'login_link'],
            self::PaymentReceipt => ['first_name', 'programme', 'amount'],
            self::CohortAllocated => ['first_name', 'programme', 'cohort_name', 'start_date'],
            self::SessionReminder => ['first_name', 'programme', 'cohort_name', 'start_date', 'time'],
            self::AssignmentDue => ['first_name', 'programme', 'assignment_name', 'days_left'],
            self::CertificateIssued => ['first_name', 'programme', 'cert_link'],
            self::PaymentExpiring => ['first_name', 'programme', 'amount', 'minutes_left'],
        };
    }

    /**
     * Placeholders a staff-created template may use: the ones a manual send can fill.
     */
    public const CUSTOM_PLACEHOLDERS = ['first_name', 'programme', 'cohort_name', 'start_date', 'login_link'];

    /**
     * Placeholders the body must keep for the message to be useful.
     *
     * @return list<string>
     */
    public function requiredPlaceholders(): array
    {
        return match ($this) {
            self::Welcome => ['set_password_link'],
            self::PaymentReceipt => ['amount'],
            default => [],
        };
    }

    /**
     * A login link must never be stored in an in-app inbox, which needs a login to read anyway.
     *
     * @return list<NotificationChannel>
     */
    public function allowedChannels(): array
    {
        return $this === self::Welcome
            ? [NotificationChannel::Email, NotificationChannel::WhatsApp]
            : NotificationChannel::cases();
    }

    /**
     * Without the welcome email a new student cannot get in.
     */
    /**
     * Sent by email even to a student who switched email off.
     */
    public function alwaysEmailed(): bool
    {
        return $this === self::Welcome || $this === self::PaymentReceipt;
    }

    public function emailIsLocked(): bool
    {
        return $this === self::Welcome;
    }

    /**
     * Sent by the scheduler, and only once staff switch it on.
     */
    public function isScheduled(): bool
    {
        return $this === self::SessionReminder || $this === self::PaymentExpiring;
    }

    /**
     * Nothing in the system sends this yet.
     */
    public function isDormant(): bool
    {
        return $this === self::AssignmentDue;
    }

    /**
     * @return array{email: bool, whatsapp: bool, in_app: bool}
     */
    public function defaultChannels(): array
    {
        // Payment, cohort placement and certificate messages also appear in the learner's own notification list.
        $inApp = in_array($this, [self::PaymentReceipt, self::CohortAllocated, self::CertificateIssued], true);

        return ['email' => true, 'whatsapp' => false, 'in_app' => $inApp];
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::Welcome => 'Your TFN Academy student account',
            self::PaymentReceipt => 'Payment Confirmed — TFN Academy',
            self::CohortAllocated => 'Cohort Confirmed — {{cohort_name}}',
            self::SessionReminder => 'Class reminder — {{cohort_name}}',
            self::AssignmentDue => 'Assignment due soon — {{assignment_name}}',
            self::CertificateIssued => 'Your certificate — TFN Academy',
            self::PaymentExpiring => 'Payment Reminder — {{programme}}',
        };
    }

    public function defaultBody(): string
    {
        return implode("\n", match ($this) {
            self::Welcome => [
                'A student account has been created for you at TFN Academy.',
                'Programme: {{programme}}',
                'Set your password to access your student portal.',
                '{{set_password_link}}',
            ],
            self::PaymentReceipt => [
                'Your payment of {{amount}} for {{programme}} has been confirmed.',
            ],
            self::CohortAllocated => [
                'You have been assigned to the {{cohort_name}} cohort for {{programme}}.',
                'Start date: {{start_date}}',
                'If you have any questions, please contact our admissions team.',
            ],
            self::SessionReminder => [
                'Hello {{first_name}}, you have a class for {{programme}} coming up.',
                'Cohort: {{cohort_name}}',
                'Date: {{start_date}}',
                'Time: {{time}}',
            ],
            self::AssignmentDue => [
                'Hello {{first_name}}, your assignment {{assignment_name}} is due in {{days_left}} days.',
            ],
            self::CertificateIssued => [
                'Your certificate for {{programme}} has been issued.',
                '{{cert_link}}',
            ],
            self::PaymentExpiring => [
                'This is a reminder that your payment of {{amount}} for {{programme}} is still outstanding.',
                'Your payment window closes in {{minutes_left}} minutes.',
                'Please complete your payment to secure your seat. Contact us if you need assistance.',
            ],
        });
    }

    /**
     * Button text for link placeholders.
     *
     * @return array<string, string>
     */
    public static function linkLabels(): array
    {
        return ['set_password_link' => 'Set your password', 'login_link' => 'Login', 'cert_link' => 'Verify your certificate'];
    }
}
