<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Students\LinkStudentEnrolments;
use App\Models\Application;
use App\Models\User;
use App\Notifications\StudentInvitationNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Finds or creates the single student account for an email address and links its enrolments.
 *
 * A set-password email is sent when the account is created. For an existing account that never set a
 * password, a new one is sent only once the previous link has expired, so a second programme (or a
 * repeated admin action) does not send duplicates. Deactivated accounts are linked but never emailed.
 * Returns null if the email belongs to a soft-deleted user (restoring is a separate admin action).
 */
final class CreateStudentUser
{
    public function __construct(
        private readonly LinkStudentEnrolments $link,
    ) {}

    public function handle(Application $application): ?User
    {
        return $this->forEmail($application->email, $application->name, $application->phone, $application);
    }

    public function forEmail(string $email, string $name, ?string $phone = null, ?Application $application = null): ?User
    {
        $email = LinkStudentEnrolments::normalise($email);
        $existing = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existing !== null) {
            return $existing->trashed() ? null : $this->adopt($existing, $application);
        }

        try {
            $user = DB::transaction(function () use ($email, $name, $phone): User {
                $user = new User;
                $user->forceFill([
                    'name' => trim($name),
                    'email' => $email,
                    'phone' => $phone,
                    'password' => Hash::make(Str::random(40)),
                    'is_active' => true,
                    'must_change_password' => true,
                    'email_verified_at' => now(),
                ])->save();

                $user->assignRole('student');

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Created by a concurrent request (e.g. the payment job and an admin action).
            return $this->adopt(User::query()->whereRaw('LOWER(email) = ?', [$email])->firstOrFail(), $application);
        }

        $this->link->handle($user);
        $this->invite($user, $application);

        return $user;
    }

    private function adopt(User $user, ?Application $application): User
    {
        if (! $user->hasRole('student')) {
            $user->assignRole('student');
        }

        $this->link->handle($user);

        if ($user->is_active && $user->must_change_password && ! $this->hasLivePasswordLink($user)) {
            $this->invite($user, $application);
        }

        return $user;
    }

    private function invite(User $user, ?Application $application): void
    {
        $user->notify(new StudentInvitationNotification(Password::broker()->createToken($user), $application));
    }

    private function hasLivePasswordLink(User $user): bool
    {
        return DB::table((string) config('auth.passwords.users.table'))
            ->where('email', $user->email)
            ->where('created_at', '>', now()->subMinutes((int) config('auth.passwords.users.expire', 60)))
            ->exists();
    }
}
