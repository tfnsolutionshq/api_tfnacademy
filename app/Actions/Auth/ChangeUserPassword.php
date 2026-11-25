<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Audit\RecordAuditLog;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Updates an authenticated user's password and revokes other active API tokens.
 */
final class ChangeUserPassword
{
    public function __construct(
        private readonly RecordAuditLog $recordAuditLog,
    ) {}

    public function handle(
        User $user,
        string $newPassword,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $user->forceFill([
            'password' => Hash::make($newPassword),
            'must_change_password' => false,
        ])->save();

        $currentToken = $user->currentAccessToken();
        if ($currentToken instanceof PersonalAccessToken) {
            $user->tokens()->whereKeyNot($currentToken->getKey())->delete();
        } else {
            $user->tokens()->delete();
        }

        $this->recordAuditLog->handle(
            actor: $user,
            action: 'auth.password_changed',
            auditable: $user,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }
}
