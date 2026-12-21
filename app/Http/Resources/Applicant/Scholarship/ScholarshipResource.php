<?php

declare(strict_types=1);

namespace App\Http\Resources\Applicant\Scholarship;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Built by `BuildScholarshipView` and `PresentAptitudeAttempt` as plain arrays with applicant-safe fields only.
 *
 * @property array<string, mixed> $resource
 */
class ScholarshipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
