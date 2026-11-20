<?php

declare(strict_types=1);

namespace App\Actions\Kids;

use App\Enums\KidsRegistrationStatus;
use App\Models\KidsProgramme;
use App\Models\KidsRegistration;
use App\Notifications\InternalKidsRegistrationAlertNotification;
use App\Notifications\KidsRegistrationConfirmationNotification;
use App\Rules\NigerianPhone;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Records a Kids & Teens registration of interest and dispatches queued notifications.
 */
final class CreateKidsRegistration
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?string $ipAddress = null): KidsRegistration
    {
        $needle = strtolower(trim((string) $data['programme']));

        $programme = KidsProgramme::query()
            ->active()
            ->where(function ($query) use ($needle): void {
                $query->whereRaw('LOWER(slug) = ?', [$needle])
                    ->orWhereRaw('LOWER(name) = ?', [$needle]);
            })
            ->firstOrFail();

        $now = CarbonImmutable::now('UTC');

        $registration = DB::transaction(function () use ($data, $programme, $ipAddress, $now): KidsRegistration {
            $reference = ReferenceGenerator::generate(
                'KID',
                static fn (string $candidate): bool => KidsRegistration::withTrashed()
                    ->where('reference', $candidate)
                    ->exists(),
            );

            return KidsRegistration::query()->create([
                'reference' => $reference,
                'status' => KidsRegistrationStatus::New,
                'kids_programme_id' => $programme->id,
                'parent_name' => trim((string) $data['parent_name']),
                'child_first_name' => trim((string) $data['child_first_name']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => NigerianPhone::normalize((string) $data['phone']),
                'age_group' => trim((string) $data['age_group']),
                'consent_at' => $now,
                'consent_version' => (string) config('tfn.consent_version', 'v1'),
                'consent_ip' => $ipAddress,
            ]);
        });

        $registration->load('programme');

        $registration->notify(new KidsRegistrationConfirmationNotification($registration));

        $mailbox = trim((string) config('tfn.mailboxes.admissions', ''));
        if ($mailbox !== '') {
            Notification::route('mail', $mailbox)
                ->notify(new InternalKidsRegistrationAlertNotification($registration));
        }

        return $registration;
    }
}
