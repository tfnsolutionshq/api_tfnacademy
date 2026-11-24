<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SiteSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiteSlot>
 */
class SiteSlotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slot_key' => fake()->unique()->slug(2),
            'label' => fake()->words(3, true),
            'section' => 'general',
            'media_asset_id' => null,
            'alt_text' => null,
        ];
    }
}
