<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Profile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{name: string, email: string, phone: string|null, state: string|null, whatsapp: string|null} $resource
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->resource['name'],
            'email' => $this->resource['email'],
            'phone' => $this->resource['phone'],
            'state' => $this->resource['state'],
            'whatsapp' => $this->resource['whatsapp'],
        ];
    }
}
