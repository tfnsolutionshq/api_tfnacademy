<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Applications;

use App\Actions\Applications\CreateApplication;
use App\Actions\Applications\LookupApplicationStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Applications\LookupApplicationStatusRequest;
use App\Http\Requests\Applications\StoreApplicationRequest;
use App\Http\Resources\Applications\ApplicationCreatedResource;
use App\Http\Resources\Applications\ApplicationStatusResource;
use App\Models\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ApplicationController extends ApiController
{
    /**
     * Submit a new paid enrolment or scholarship application.
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     * Accepts an optional Idempotency-Key header for safe replay.
     */
    public function store(StoreApplicationRequest $request, CreateApplication $action): JsonResponse
    {
        $idempotencyKey = $this->resolveIdempotencyKey($request);
        $requestHash = $idempotencyKey !== null ? $this->computeRequestHash($request) : null;

        if ($idempotencyKey !== null && $requestHash !== null) {
            $existing = IdempotencyKey::query()
                ->where('route', 'api.v1.applications.store')
                ->where('key', $idempotencyKey)
                ->where('expires_at', '>', now('UTC'))
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new ConflictHttpException('Idempotency-Key has already been used with a different payload.');
                }

                return response()->json($existing->response_body, $existing->response_status);
            }
        }

        $document = $request->file('document');
        $uploadedDocument = $document instanceof UploadedFile ? $document : null;

        $result = $action->handle(
            data: $request->validated(),
            document: $uploadedDocument,
            ipAddress: $request->ip(),
        );

        $response = $this->created(new ApplicationCreatedResource($result));

        if ($idempotencyKey !== null) {
            /** @var array<string, mixed>|null $payload */
            $payload = $response->getData(true);

            if (is_array($payload)) {
                IdempotencyKey::query()->updateOrCreate(
                    [
                        'route' => 'api.v1.applications.store',
                        'key' => $idempotencyKey,
                    ],
                    [
                        'request_hash' => $requestHash,
                        'response_status' => 201,
                        'response_body' => $payload,
                        'expires_at' => now('UTC')->addHours(24),
                    ],
                );
            }
        }

        return $response;
    }

    /**
     * Look up an application's status using its reference and applicant email or verification token.
     *
     * Public endpoint (no permission required). Rate limited to prevent reference enumeration.
     */
    public function show(
        string $reference,
        LookupApplicationStatusRequest $request,
        LookupApplicationStatus $action,
    ): ApplicationStatusResource {
        $application = $action->handle(
            reference: $reference,
            email: $request->applicantEmail(),
            token: $request->statusToken(),
        );

        return new ApplicationStatusResource($application);
    }

    private function resolveIdempotencyKey(StoreApplicationRequest $request): ?string
    {
        $raw = $request->header('Idempotency-Key');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' ? substr($trimmed, 0, 128) : null;
    }

    private function computeRequestHash(StoreApplicationRequest $request): string
    {
        $payload = $request->safe()->except(['document']);
        $file = $request->file('document');

        if ($file instanceof UploadedFile) {
            $realPath = $file->getRealPath();
            $payload['_document'] = [
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'sha256' => is_string($realPath) && $realPath !== '' ? hash_file('sha256', $realPath) : '',
            ];
        }

        return hash('sha256', (string) json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
