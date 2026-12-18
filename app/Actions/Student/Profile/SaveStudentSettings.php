<?php

declare(strict_types=1);

namespace App\Actions\Student\Profile;

use App\Actions\Audit\RecordAuditLog;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves a student's own account and profile fields. Audits the names of the fields that changed, never their values.
 */
final class SaveStudentSettings
{
    public function __construct(private readonly RecordAuditLog $auditLog) {}

    /**
     * @param  array<string, mixed>  $account  columns on `users`
     * @param  array<string, mixed>  $settings  columns on `student_profiles`
     */
    public function handle(
        User $student,
        string $action,
        string $summary,
        array $account = [],
        array $settings = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): User {
        return DB::transaction(function () use ($student, $action, $summary, $account, $settings, $ipAddress, $userAgent): User {
            // Locked so two first saves cannot both create the profile.
            $student = User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $profile = StudentProfile::forUser($student);

            $student->fill($account);
            $profile->fill($settings);

            $changed = array_keys([...$student->getDirty(), ...array_intersect_key($profile->getDirty(), $settings)]);

            if ($changed === []) {
                return $student;
            }

            $student->save();
            $profile->save();

            $this->auditLog->handle(
                actor: $student,
                action: $action,
                auditable: $student,
                metadata: ['fields' => $changed],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                text: "{$student->name} {$summary}",
            );

            return $student;
        });
    }
}
