<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TemplateKey;
use App\Models\NotificationTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Templates are unique per key and created by migration; override `key` when making one.
 *
 * @extends Factory<NotificationTemplate>
 */
class NotificationTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = TemplateKey::CohortAllocated;

        return [
            'key' => $key,
            'subject' => $key->defaultSubject(),
            'body' => $key->defaultBody(),
            'channels' => $key->defaultChannels(),
            'automatic_enabled' => false,
        ];
    }
}
