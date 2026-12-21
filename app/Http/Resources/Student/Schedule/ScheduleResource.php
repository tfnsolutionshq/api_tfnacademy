<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Schedule;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The schedule responses are built by the Schedule actions as plain arrays, with learner-safe fields only.
 *
 * @property array<string, mixed> $resource
 */
class ScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
