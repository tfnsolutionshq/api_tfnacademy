<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Audit\RecordAuditLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Resets a user password and revokes active API tokens.
 */
final class ResetUserPassword
{
    public function __construct(
        private readonly RecordAuditLog $recordAuditLog,
    ) {}

    public function handle(
        string $email,
        string $token,
        string $password,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $normalizedEmail = strtolower(trim($email));

        $status = Password::broker()->reset(
            [
                'email' => $normalizedEmail,
                'token' => $token,
                'password' => $password,
                'password_confirmation' => $password,
            ],
            function (User $user, string $newPassword) use ($ipAddress, $userAgent): void {
                $user->forceFill([
                    'password' => Hash::make($newPassword),
                    'remember_token' => Str::random(60),
                    'must_change_password' => false,
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));

                $this->recordAuditLog->handle(
                    actor: $user,
                    action: 'auth.password_reset',
                    auditable: $user,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }
    }
}
