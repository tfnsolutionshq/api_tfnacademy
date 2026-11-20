<?php

declare(strict_types=1);

namespace App\Actions\Contact;

use App\Enums\ContactMessageStatus;
use App\Models\ContactMessage;
use App\Notifications\ContactMessageConfirmationNotification;
use App\Notifications\InternalContactMessageAlertNotification;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Persists a public contact message and dispatches queued confirmation and alert emails.
 */
final class CreateContactMessage
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?string $ipAddress = null): ContactMessage
    {
        $now = CarbonImmutable::now('UTC');
        $hasConsent = filter_var($data['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $rawPhone = isset($data['phone']) && is_string($data['phone']) ? trim($data['phone']) : '';

        $contactMessage = DB::transaction(function () use ($data, $rawPhone, $hasConsent, $ipAddress, $now): ContactMessage {
            $reference = ReferenceGenerator::generate(
                'MSG',
                static fn (string $candidate): bool => ContactMessage::withTrashed()
                    ->where('reference', $candidate)
                    ->exists(),
            );

            return ContactMessage::query()->create([
                'reference' => $reference,
                'status' => ContactMessageStatus::New,
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => $rawPhone !== '' ? $rawPhone : null,
                'topic' => trim((string) $data['topic']),
                'message' => trim((string) $data['message']),
                'consent_at' => $hasConsent ? $now : null,
                'consent_version' => $hasConsent ? (string) config('tfn.consent_version', 'v1') : null,
                'consent_ip' => $hasConsent ? $ipAddress : null,
            ]);
        });

        $contactMessage->notify(new ContactMessageConfirmationNotification($contactMessage));

        $mailbox = trim((string) config('tfn.mailboxes.contact', ''));
        if ($mailbox !== '') {
            Notification::route('mail', $mailbox)
                ->notify(new InternalContactMessageAlertNotification($contactMessage));
        }

        return $contactMessage;
    }
}
