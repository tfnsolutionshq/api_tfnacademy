<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\Admin\AdminResource;
use App\Models\InboxRequest;
use Illuminate\Http\Request;

/**
 * @mixin InboxRequest
 */
class InboxRequestResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'reference' => $this->reference,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'subject' => $this->subject,
            'owner' => $this->owner !== null ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null,
            'created_at' => $this->iso($this->created_at),
            'resolved_at' => $this->iso($this->resolved_at),
        ];
    }
}
