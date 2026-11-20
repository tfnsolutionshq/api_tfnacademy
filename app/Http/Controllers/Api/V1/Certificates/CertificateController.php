<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Certificates;

use App\Actions\Certificates\VerifyCertificate;
use App\Enums\ApiErrorCode;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Certificates\CertificateVerificationResource;
use Illuminate\Http\JsonResponse;

class CertificateController extends ApiController
{
    /**
     * Verify a graduate certificate by certificate number (case-insensitive, trimmed).
     *
     * Public endpoint (no permission required). Throttled to 10 requests per minute per IP.
     */
    public function verify(string $number, VerifyCertificate $action): JsonResponse
    {
        $certificate = $action->handle($number);

        if ($certificate === null) {
            return $this->error(
                "We couldn't verify that certificate number. Please check the number and try again.",
                ApiErrorCode::NotFound,
                404,
            );
        }

        return $this->ok(new CertificateVerificationResource($certificate));
    }
}
