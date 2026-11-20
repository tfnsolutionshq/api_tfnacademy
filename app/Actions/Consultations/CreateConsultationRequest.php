<?php

declare(strict_types=1);

namespace App\Actions\Consultations;

use App\Enums\ConsultationStatus;
use App\Models\ConsultationRequest;
use App\Models\Programme;
use App\Notifications\ConsultationConfirmationNotification;
use App\Notifications\InternalConsultationAlertNotification;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Records a hire-talent consultation request and dispatches queued notifications.
 */
final class CreateConsultationRequest
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?string $ipAddress = null): ConsultationRequest
    {
        $rawNeed = trim((string) $data['need']);
        $canonicalNeed = 'Not sure yet';

        if (strcasecmp($rawNeed, 'Not sure yet') !== 0) {
            $needle = strtolower($rawNeed);
            $programme = Programme::query()
                ->published()
                ->where(function ($query) use ($needle): void {
                    $query->whereRaw('LOWER(short_name) = ?', [$needle])
                        ->orWhereRaw('LOWER(slug) = ?', [$needle]);
                })
                ->firstOrFail();

            $canonicalNeed = $programme->short_name;
        }

        $now = CarbonImmutable::now('UTC');
        $hasConsent = filter_var($data['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $rawTalentId = isset($data['talent_id']) && is_string($data['talent_id']) ? trim($data['talent_id']) : '';
        $rawTalentCode = isset($data['talent_code']) && is_string($data['talent_code']) ? trim($data['talent_code']) : '';

        $consultation = DB::transaction(function () use (
            $data,
            $canonicalNeed,
            $rawTalentId,
            $rawTalentCode,
            $hasConsent,
            $ipAddress,
            $now,
        ): ConsultationRequest {
            $reference = ReferenceGenerator::generate(
                'CON',
                static fn (string $candidate): bool => ConsultationRequest::withTrashed()
                    ->where('reference', $candidate)
                    ->exists(),
            );

            return ConsultationRequest::query()->create([
                'reference' => $reference,
                'status' => ConsultationStatus::New,
                'name' => trim((string) $data['name']),
                'company' => trim((string) $data['company']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => trim((string) $data['phone']),
                'need' => $canonicalNeed,
                'engagement_type' => trim((string) $data['engagement_type']),
                'budget_range' => trim((string) $data['budget_range']),
                'message' => trim((string) $data['message']),
                'talent_id' => $rawTalentId !== '' ? $rawTalentId : null,
                'talent_code' => $rawTalentCode !== '' ? $rawTalentCode : null,
                'consent_at' => $hasConsent ? $now : null,
                'consent_version' => $hasConsent ? (string) config('tfn.consent_version', 'v1') : null,
                'consent_ip' => $hasConsent ? $ipAddress : null,
            ]);
        });

        $consultation->notify(new ConsultationConfirmationNotification($consultation));

        $mailbox = trim((string) config('tfn.mailboxes.consultations', ''));
        if ($mailbox !== '') {
            Notification::route('mail', $mailbox)
                ->notify(new InternalConsultationAlertNotification($consultation));
        }

        return $consultation;
    }
}
