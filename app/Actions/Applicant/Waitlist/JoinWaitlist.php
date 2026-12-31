<?php

declare(strict_types=1);

namespace App\Actions\Applicant\Waitlist;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\StartingPoint;
use App\Models\Programme;
use App\Models\Setting;
use App\Models\WaitlistEntry;
use App\Notifications\AdmissionsNewWaitlistEntryNotification;
use App\Notifications\ApplicantWaitlistNotification;
use App\Rules\NigerianPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Adds someone to a programme's waitlist. One entry per email and programme: a repeat changes nothing and sends
 * nothing, because an anonymous caller must not be able to overwrite or probe another person's entry.
 */
final class JoinWaitlist
{
    public function __construct(private readonly RecordAuditLog $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function handle(array $data, ?string $ipAddress = null, ?string $userAgent = null): Programme
    {
        $programme = Programme::query()
            ->published()
            ->with('levels')
            ->where('slug', (string) $data['programme_slug'])
            ->firstOrFail();

        $phone = NigerianPhone::normalize((string) $data['phone']);
        $text = static fn (string $key): ?string => isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== ''
            ? trim($data[$key])
            : null;
        $guardianPhone = $text('guardian_phone');
        $whatsapp = $text('whatsapp');

        $entry = DB::transaction(function () use ($data, $programme, $phone, $text, $guardianPhone, $whatsapp, $ipAddress, $userAgent): WaitlistEntry {
            $entry = WaitlistEntry::query()->firstOrCreate(
                ['programme_id' => $programme->id, 'email' => strtolower(trim((string) $data['email']))],
                [
                    'starting_point' => $programme->levels->count() >= 2
                        ? StartingPoint::from((string) $data['starting_point'])
                        : StartingPoint::Beginner,
                    'name' => trim((string) $data['name']),
                    'gender' => trim((string) $data['gender']),
                    'dob' => trim((string) $data['dob']),
                    'guardian_name' => $text('guardian_name'),
                    'guardian_phone' => $guardianPhone !== null ? NigerianPhone::normalize($guardianPhone) : null,
                    'phone' => $phone,
                    'whatsapp' => $whatsapp !== null ? NigerianPhone::normalize($whatsapp) : $phone,
                    'state' => trim((string) $data['state']),
                    'heard_about' => $text('heard_about'),
                    'environment' => strtolower(trim((string) $data['environment'])),
                    'consent_at' => now(),
                    'consent_version' => (string) config('tfn.consent_version', 'v1'),
                    'consent_ip' => $ipAddress,
                    'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
                ],
            );

            if ($entry->wasRecentlyCreated) {
                $this->audit->handle(
                    actor: null,
                    action: 'waitlist.joined',
                    auditable: $entry,
                    metadata: ['programme' => $programme->slug],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            }

            return $entry;
        });

        if ($entry->wasRecentlyCreated) {
            $this->notify($entry->setRelation('programme', $programme));
        }

        return $programme;
    }

    private function notify(WaitlistEntry $entry): void
    {
        // Sent immediately (no queue). A mail failure must not undo or fail the signup, so it is reported only.
        try {
            $entry->notify(new ApplicantWaitlistNotification($entry));
        } catch (\Throwable $e) {
            report($e);
        }

        $configured = Setting::getValue('contact_email');
        $mailbox = is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : (string) config('mail.from.address', 'info@tfnacademy.ng');

        if ($mailbox !== '') {
            try {
                Notification::route('mail', $mailbox)->notify(new AdmissionsNewWaitlistEntryNotification($entry));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
