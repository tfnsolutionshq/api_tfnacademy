<?php

declare(strict_types=1);

namespace App\Actions\Applications;

use App\Models\Application;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Safely looks up an application's status by reference combined with email and/or verification token.
 */
final class LookupApplicationStatus
{
    public function handle(string $reference, ?string $email = null, ?string $token = null): Application
    {
        $normalizedRef = strtoupper(trim($reference));

        $application = Application::query()
            ->with(['programme', 'cohort', 'scholarship', 'scholarshipDetail'])
            ->where('reference', $normalizedRef)
            ->first();

        if ($application === null) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        $hasEmail = $email !== null && trim($email) !== '';
        $hasToken = $token !== null && trim($token) !== '';

        if (! $hasEmail && ! $hasToken) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        if ($hasEmail && ! $application->matchesEmail($email)) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        if ($hasToken && ! $application->verifyStatusToken(trim($token))) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        return $application;
    }
}
