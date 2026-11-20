<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Password;

/**
 * Sends a password reset link if the account exists.
 */
final class SendPasswordResetLink
{
    public function handle(string $email): string
    {
        return Password::broker()->sendResetLink([
            'email' => strtolower(trim($email)),
        ]);
    }
}
