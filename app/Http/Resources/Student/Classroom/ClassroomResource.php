<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Classroom;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The classroom responses are built by the Classroom actions as plain arrays, with learner-safe fields only.
 *
 * @property array<string, mixed> $resource
 */
class ClassroomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
