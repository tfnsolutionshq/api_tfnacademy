<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `feature:{flag}` - a switched-off feature behaves as if the route did not exist.
 */
final class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $flag): Response
    {
        if (! Features::enabled($flag)) {
            return response()->json([
                'message' => 'This feature is not available at the moment.',
                'errors' => (object) [],
                'code' => ApiErrorCode::FeatureDisabled->value,
            ], 404);
        }

        return $next($request);
    }
}
