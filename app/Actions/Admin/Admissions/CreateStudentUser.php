<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Models\Application;
use App\Models\User;
use App\Notifications\StudentInvitationNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Finds or creates a student User for an application and emails a set-password link.
 * Returns null if the email belongs to a soft-deleted user (can't be recovered here).
 */
final class CreateStudentUser
{
    public function handle(Application $application): ?User
    {
        $email = strtolower(trim($application->email));

        // Soft-deleted: skip — restoring is a separate admin action.
        $deleted = User::withTrashed()->where('email', $email)->whereNotNull('deleted_at')->first();
        if ($deleted !== null) {
            return null;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            if (! $existing->is_active) {
                // Deactivated accounts remain deactivated; return them without sending.
                return $existing;
            }

            // Already has an account: re-send only if they have no password set yet.
            if ($existing->must_change_password) {
                $token = Password::broker()->createToken($existing);
                $existing->notify(new StudentInvitationNotification($token, $application));
            }

            return $existing;
        }

        $user = new User;
        $user->forceFill([
            'name' => trim($application->name),
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
            'is_active' => true,
            'must_change_password' => true,
            'email_verified_at' => now(),
        ])->save();

        $user->assignRole('student');

        $application->loadMissing('programme');
        $token = Password::broker()->createToken($user);
        $user->notify(new StudentInvitationNotification($token, $application));

        return $user;
    }
}
