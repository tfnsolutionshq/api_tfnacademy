<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Notifications;

use App\Http\Resources\Admin\AdminResource;
use App\Models\NotificationDelivery;
use Illuminate\Http\Request;

/**
 * @mixin NotificationDelivery
 */
class DeliveryResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'template' => $this->template_key,
            'channel' => $this->channel,
            'recipient' => $this->recipient,
            'status' => $this->status,
            'error' => $this->error,
            'attempts' => $this->attempts,
            'created_at' => $this->iso($this->resource->created_at),
            'updated_at' => $this->iso($this->resource->updated_at),
        ];
    }
}
