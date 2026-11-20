<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ApplicationSubmitted;
use App\Models\Setting;
use App\Notifications\AdmissionsNewApplicationNotification;
use App\Notifications\ApplicantApplicationSubmittedNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Dispatches queued confirmation and admissions alert notifications when an application is submitted.
 */
final class SendApplicationSubmittedNotifications
{
    public function handle(ApplicationSubmitted $event): void
    {
        $application = $event->application;

        $application->notify(new ApplicantApplicationSubmittedNotification($application));

        $admissionsEmail = Setting::getValue('contact_email');
        $targetEmail = is_string($admissionsEmail) && trim($admissionsEmail) !== ''
            ? trim($admissionsEmail)
            : (string) config('mail.from.address', 'info@tfnacademy.ng');

        if ($targetEmail !== '') {
            Notification::route('mail', $targetEmail)
                ->notify(new AdmissionsNewApplicationNotification($application));
        }
    }
}
