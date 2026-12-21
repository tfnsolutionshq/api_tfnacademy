<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Scholarships;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Built by `ShowAptitudeTest` as a plain array (staff see correct answers).
 *
 * @property array<string, mixed> $resource
 */
class AptitudeTestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
