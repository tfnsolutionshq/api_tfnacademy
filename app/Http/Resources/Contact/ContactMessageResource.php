<?php

declare(strict_types=1);

namespace App\Http\Resources\Contact;

use App\Models\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ContactMessage
 */
class ContactMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'topic' => $this->topic,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
