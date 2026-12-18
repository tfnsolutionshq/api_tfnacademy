<?php

declare(strict_types=1);

namespace App\Actions\Applications\Payments;

use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Replays the saved response for a repeated `Idempotency-Key`, scoped to one caller and application.
 */
final class ReplayByIdempotencyKey
{
    /**
     * @param  Closure(): JsonResponse  $perform
     */
    public function handle(string $route, string $scope, ?string $key, string $fingerprint, Closure $perform): JsonResponse
    {
        if ($key === null || trim($key) === '') {
            return $perform();
        }

        $scoped = hash('sha256', $scope.'|'.trim($key));
        $hash = hash('sha256', $fingerprint);
        $existing = IdempotencyKey::query()->where('route', $route)->where('key', $scoped)->where('expires_at', '>', now('UTC'))->first();

        if ($existing !== null) {
            if (! hash_equals($existing->request_hash, $hash)) {
                throw new ConflictHttpException('Idempotency-Key has already been used with a different payload.');
            }

            return response()->json($existing->response_body, $existing->response_status);
        }

        $response = $perform();

        IdempotencyKey::query()->updateOrCreate(
            ['route' => $route, 'key' => $scoped],
            [
                'request_hash' => $hash,
                'response_status' => $response->getStatusCode(),
                'response_body' => $response->getData(true),
                'expires_at' => now('UTC')->addHours(24),
            ],
        );

        return $response;
    }
}
