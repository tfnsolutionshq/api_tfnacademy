<?php

declare(strict_types=1);

namespace App\Actions\Corporate;

use App\Enums\CorporateDeliveryPreference;
use App\Enums\CorporateRequestStatus;
use App\Models\CorporateRequest;
use App\Models\CorporateTrainingArea;
use App\Notifications\CorporateRequestConfirmationNotification;
use App\Notifications\InternalCorporateRequestAlertNotification;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Records a corporate training proposal request and dispatches queued notifications.
 */
final class CreateCorporateRequest
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?string $ipAddress = null): CorporateRequest
    {
        $activeAreas = CorporateTrainingArea::query()
            ->active()
            ->get(['slug', 'name']);

        $lookup = [];
        foreach ($activeAreas as $area) {
            $lookup[strtolower($area->slug)] = $area->name;
            $lookup[strtolower($area->name)] = $area->name;
        }

        $canonicalAreas = [];
        foreach ((array) $data['training_areas'] as $item) {
            $key = strtolower(trim((string) $item));
            if (isset($lookup[$key]) && ! in_array($lookup[$key], $canonicalAreas, true)) {
                $canonicalAreas[] = $lookup[$key];
            }
        }

        $now = CarbonImmutable::now('UTC');
        $hasConsent = filter_var($data['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $corporateRequest = DB::transaction(function () use ($data, $canonicalAreas, $hasConsent, $ipAddress, $now): CorporateRequest {
            $reference = ReferenceGenerator::generate(
                'CRP',
                static fn (string $candidate): bool => CorporateRequest::withTrashed()
                    ->where('reference', $candidate)
                    ->exists(),
            );

            return CorporateRequest::query()->create([
                'reference' => $reference,
                'status' => CorporateRequestStatus::New,
                'organisation' => trim((string) $data['organisation']),
                'industry' => trim((string) $data['industry']),
                'team_size' => trim((string) $data['team_size']),
                'training_areas' => $canonicalAreas,
                'delivery_preference' => CorporateDeliveryPreference::from(strtolower(trim((string) $data['delivery_preference']))),
                'contact_name' => trim((string) $data['contact_name']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => trim((string) $data['phone']),
                'message' => trim((string) $data['message']),
                'consent_at' => $hasConsent ? $now : null,
                'consent_version' => $hasConsent ? (string) config('tfn.consent_version', 'v1') : null,
                'consent_ip' => $hasConsent ? $ipAddress : null,
            ]);
        });

        $corporateRequest->notify(new CorporateRequestConfirmationNotification($corporateRequest));

        $mailbox = trim((string) config('tfn.mailboxes.corporate', ''));
        if ($mailbox !== '') {
            Notification::route('mail', $mailbox)
                ->notify(new InternalCorporateRequestAlertNotification($corporateRequest));
        }

        return $corporateRequest;
    }
}
