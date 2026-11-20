<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Audit\RecordAuditLog;
use App\Models\PersonalAccessToken;
use App\Models\User;

/**
 * Revokes the current API token or all tokens for a user.
 */
final class RevokeApiTokens
{
    public function __construct(
        private readonly RecordAuditLog $recordAuditLog,
    ) {}

    public function handle(
        User $user,
        bool $all = false,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        if ($all) {
            $user->tokens()->delete();
        } else {
            $currentToken = $user->currentAccessToken();

            if ($currentToken instanceof PersonalAccessToken) {
                $currentToken->delete();
            }
        }

        $this->recordAuditLog->handle(
            actor: $user,
            action: $all ? 'auth.logout_all' : 'auth.logout',
            auditable: $user,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }
}
