<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\HealthResource;
use Carbon\CarbonImmutable;

class HealthController extends ApiController
{
    /**
     * Health check endpoint.
     */
    public function __invoke(): HealthResource
    {
        return new HealthResource([
            'status' => 'ok',
            'timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
        ]);
    }
}
