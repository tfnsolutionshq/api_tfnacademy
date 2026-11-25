<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests from deactivated users even when their token is still valid.
 * Null-safe: guests are left for the `auth` middleware to reject (401).
 */
final class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->is_active) {
            return response()->json([
                'message' => 'This account has been deactivated.',
                'errors' => (object) [],
                'code' => ApiErrorCode::AccountDeactivated->value,
            ], 403);
        }

        return $next($request);
    }
}
