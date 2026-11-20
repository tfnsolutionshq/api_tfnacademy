<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ContactMessageStatus;
use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'MSG-'.fake()->unique()->numerify('#####'),
            'status' => ContactMessageStatus::New,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'topic' => 'Choosing a programme',
            'message' => fake()->paragraph(),
            'replied_at' => null,
            'replied_by' => null,
            'reply_note' => null,
            'consent_at' => null,
            'consent_version' => null,
            'consent_ip' => null,
            'assigned_to' => null,
            'notes' => null,
        ];
    }
}
