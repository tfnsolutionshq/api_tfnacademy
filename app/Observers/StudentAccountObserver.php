<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ApplicationStatus;
use App\Jobs\ProvisionStudentAccount;
use App\Models\Application;
use Throwable;

/**
 * Covers payments that no admin action touches (online checkout) without changing the payment classes.
 * Queued after commit, and never allowed to fail a payment.
 */
final class StudentAccountObserver
{
    public function updated(Application $application): void
    {
        if (! $application->wasChanged('status')
            || ! in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)) {
            return;
        }

        try {
            ProvisionStudentAccount::dispatch($application->id)->afterCommit();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
