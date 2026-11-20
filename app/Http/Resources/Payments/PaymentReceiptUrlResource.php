<?php

declare(strict_types=1);

namespace App\Http\Resources\Payments;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{reference: string, url: string, expires_at: string} $resource
 */
class PaymentReceiptUrlResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->resource['reference'],
            'url' => $this->resource['url'],
            'expires_at' => $this->resource['expires_at'],
        ];
    }
}
