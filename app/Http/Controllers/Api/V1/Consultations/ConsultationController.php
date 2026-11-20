<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consultations;

use App\Actions\Consultations\CreateConsultationRequest;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Consultations\StoreConsultationRequest;
use App\Http\Resources\Consultations\ConsultationRequestResource;
use Illuminate\Http\JsonResponse;

class ConsultationController extends ApiController
{
    /**
     * Submit a hire-talent consultation request.
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     */
    public function store(StoreConsultationRequest $request, CreateConsultationRequest $action): JsonResponse
    {
        $consultation = $action->handle(
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        return $this->created(new ConsultationRequestResource($consultation));
    }
}
