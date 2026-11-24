<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Media;

use App\Actions\Media\GetSiteSlots;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Media\SiteSlotsResource;
use Illuminate\Http\JsonResponse;

class SiteSlotController extends ApiController
{
    /**
     * Retrieve a map of site media slot keys to public asset URLs (null when unset).
     *
     * Public endpoint (no permission required).
     */
    public function __invoke(GetSiteSlots $action): JsonResponse
    {
        $result = $action->handle();

        return $this->ok(new SiteSlotsResource($result), [
            'alt_texts' => $result['alt_texts'],
        ]);
    }
}
