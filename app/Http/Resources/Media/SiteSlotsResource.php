<?php

declare(strict_types=1);

namespace App\Http\Resources\Media;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *   slots: array<string, string|null>,
 *   alt_texts: array<string, string|null>
 * } $resource
 */
class SiteSlotsResource extends JsonResource
{
    /**
     * @return array<string, string|null>
     */
    public function toArray(Request $request): array
    {
        return $this->resource['slots'];
    }
}
