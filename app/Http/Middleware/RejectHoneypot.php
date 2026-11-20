<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects automated public form submissions that populate the honeypot field.
 */
final class RejectHoneypot
{
    public function handle(Request $request, Closure $next, ?string $field = null): Response
    {
        $honeypotField = $field ?? (string) config('tfn.honeypot_field', 'website');

        if ($honeypotField !== '' && $request->filled($honeypotField)) {
            return response()->json([
                'message' => 'Unable to process submission.',
                'errors' => [
                    $honeypotField => ['Submission rejected.'],
                ],
                'code' => ApiErrorCode::ValidationFailed->value,
            ], 422);
        }

        return $next($request);
    }
}
