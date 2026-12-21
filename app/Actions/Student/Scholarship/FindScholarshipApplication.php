<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Actions\Applications\LookupApplicationStatus;
use App\Actions\Student\Shared\OwnRecords;
use App\Enums\ApplicationType;
use App\Models\Application;
use App\Models\AptitudeAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Finds a scholarship application for its owner and nobody else. Someone else's application, one that is not a
 * scholarship application, a wrong email or token and an unknown reference are all the same 404.
 */
final class FindScholarshipApplication
{
    public function __construct(
        private readonly OwnRecords $own,
        private readonly LookupApplicationStatus $lookup,
    ) {}

    /** A signed-in student: through the account. */
    public function forStudent(User $student, string $reference): Application
    {
        return $this->own->applications($student)
            ->where('type', ApplicationType::Scholarship->value)
            ->where('reference', strtoupper(trim($reference)))
            ->with(['programme', 'cohort', 'scholarship', 'scholarshipDetail'])
            ->firstOrFail();
    }

    /** An applicant with no account: by reference plus the email or status token, checked on every call. */
    public function forApplicant(string $reference, ?string $email, ?string $token): Application
    {
        $application = $this->lookup->handle($reference, $email, $token);

        if ($application->type !== ApplicationType::Scholarship) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$reference]);
        }

        return $application;
    }

    /**
     * An attempt of THIS application. Another application's attempt is the same 404 as a missing one.
     */
    public function attempt(Application $application, string $attemptId): AptitudeAttempt
    {
        return AptitudeAttempt::query()->where('application_id', $application->id)->whereKey($attemptId)->firstOrFail();
    }
}
