<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Notifications;

use App\Enums\NotificationChannel;
use App\Http\Resources\Admin\AdminResource;
use App\Models\NotificationTemplate;
use Illuminate\Http\Request;

/**
 * @mixin NotificationTemplate
 */
class TemplateResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $enabled = $this->resource->enabledChannels();
        $channels = [];
        $system = $this->resource->system();

        foreach (NotificationChannel::cases() as $channel) {
            $channels[$channel->value] = in_array($channel, $enabled, true);
        }

        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->resource->label(),
            'label' => $this->resource->label(),
            'description' => $this->description,
            // Built-in messages cannot be deleted.
            'system' => $system !== null,
            'subject' => $this->subject,
            'body' => $this->body,
            'placeholders' => $this->resource->placeholders(),
            'required_placeholders' => $system?->requiredPlaceholders() ?? [],
            'channels' => $channels,
            'allowed_channels' => array_map(static fn (NotificationChannel $c): string => $c->value, $this->resource->allowedChannels()),
            'email_locked' => $this->resource->emailIsLocked(),
            'scheduled' => $system?->isScheduled() ?? false,
            'automatic_enabled' => $this->automatic_enabled,
            // True when nothing in the system sends this message yet.
            'dormant' => $system?->isDormant() ?? false,
            'updated_at' => $this->iso($this->resource->updated_at),
        ];
    }
}
