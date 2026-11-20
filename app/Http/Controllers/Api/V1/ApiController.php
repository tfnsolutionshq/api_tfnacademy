<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base controller for v1 API endpoints providing consistent response envelopes.
 */
abstract class ApiController extends Controller
{
    /**
     * @param  array<string, mixed>|JsonResource  $data
     * @param  array<string, mixed>  $meta
     */
    protected function ok(array|JsonResource $data, array $meta = []): JsonResponse
    {
        return $this->envelope($data, 200, $meta);
    }

    /**
     * @param  array<string, mixed>|JsonResource  $data
     * @param  array<string, mixed>  $meta
     */
    protected function created(array|JsonResource $data, array $meta = []): JsonResponse
    {
        return $this->envelope($data, 201, $meta);
    }

    protected function noContent(): JsonResponse
    {
        return response()->json([], 204);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    protected function error(
        string $message,
        ApiErrorCode $code,
        int $status,
        array $errors = [],
    ): JsonResponse {
        return response()->json([
            'message' => $message,
            'errors' => $errors === [] ? (object) [] : $errors,
            'code' => $code->value,
        ], $status);
    }

    /**
     * @param  array<string, mixed>|JsonResource  $data
     * @param  array<string, mixed>  $meta
     */
    private function envelope(array|JsonResource $data, int $status, array $meta = []): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $response = $data->response()->setStatusCode($status);

            if ($meta !== []) {
                $payload = $response->getData(true);
                if (is_array($payload)) {
                    $payload['meta'] = array_merge($payload['meta'] ?? [], $meta);
                    $response->setData($payload);
                }
            }

            return $response;
        }

        $payload = ['data' => $data];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }
}
