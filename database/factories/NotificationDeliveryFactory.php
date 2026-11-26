<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\NotificationDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NotificationDelivery>
 */
class NotificationDeliveryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'notification_id' => (string) Str::uuid(),
            'template_key' => 'cohort_allocated',
            'channel' => 'email',
            'recipient' => 'a***@example.com',
            'status' => 'sent',
            'attempts' => 1,
        ];
    }
}
