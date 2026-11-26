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

        foreach (NotificationChannel::cases() as $channel) {
            $channels[$channel->value] = in_array($channel, $enabled, true);
        }

        return [
            'id' => $this->id,
            'key' => $this->key->value,
            'label' => $this->key->label(),
            'subject' => $this->subject,
            'body' => $this->body,
            'placeholders' => $this->key->placeholders(),
            'required_placeholders' => $this->key->requiredPlaceholders(),
            'channels' => $channels,
            'allowed_channels' => array_map(static fn (NotificationChannel $c): string => $c->value, $this->key->allowedChannels()),
            'email_locked' => $this->key->emailIsLocked(),
            'scheduled' => $this->key->isScheduled(),
            'automatic_enabled' => $this->automatic_enabled,
            // True when nothing in the system sends this message yet.
            'dormant' => $this->key->isDormant(),
            'updated_at' => $this->iso($this->resource->updated_at),
        ];
    }
}
