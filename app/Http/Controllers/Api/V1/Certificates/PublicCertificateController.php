<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Certificates;

use App\Actions\Certificates\VerifyCertificate;
use App\Enums\ApiErrorCode;
use App\Enums\CertificateStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Certificates\CertificateVerificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicCertificateController extends ApiController
{
    /**
     * Verify a certificate. A revoked one answers 200 with `valid: false`; an unknown number is 404.
     *
     * Public endpoint (no permission required). Shares the certificate-verify throttle. Never cached.
     */
    public function show(Request $request, string $number, VerifyCertificate $verify): JsonResponse
    {
        $certificate = $verify->handle($number);

        $response = $certificate === null
            ? $this->error(
                "We couldn't verify that certificate number. Please check the number and try again.",
                ApiErrorCode::NotFound,
                404,
            )
            : $this->ok([
                ...(new CertificateVerificationResource($certificate))->toArray($request),
                'valid' => $certificate->status === CertificateStatus::Valid,
            ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
