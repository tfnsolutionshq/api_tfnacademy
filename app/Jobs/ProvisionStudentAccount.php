<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Admin\Admissions\CreateStudentUser;
use App\Models\Application;
use App\Models\Role;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Gives a paid applicant their student account (invite only if it is new). Idempotent.
 */
final class ProvisionStudentAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        private readonly string $applicationId,
    ) {}

    public function handle(CreateStudentUser $createStudentUser): void
    {
        // Without the seeded role there is nothing to give; never let that surface in a payment.
        if (Role::query()->where('name', 'student')->doesntExist()) {
            return;
        }

        $application = Application::query()->with('programme')->find($this->applicationId);

        if ($application !== null) {
            $createStudentUser->handle($application);
        }
    }
}
