<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{status: string, timestamp: string} $resource
 */
class HealthResource extends JsonResource
{
    /**
     * @return array{status: string, timestamp: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->resource['status'],
            'timestamp' => $this->resource['timestamp'],
        ];
    }
}
