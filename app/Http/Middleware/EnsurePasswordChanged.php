<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks admin routes until a staff member created by an admin has set their own password.
 * Password change itself lives under /api/v1/auth/change-password and is not blocked.
 */
final class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password) {
            return response()->json([
                'message' => 'You must change your password before using the admin API.',
                'errors' => (object) [],
                'code' => ApiErrorCode::PasswordChangeRequired->value,
            ], 403);
        }

        return $next($request);
    }
}
