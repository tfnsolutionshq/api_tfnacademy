<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LookupGroup;
use App\Models\LookupOption;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LookupOption>
 */
class LookupOptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $label = ucwords(fake()->unique()->words(2, true));

        return [
            'group' => LookupGroup::States,
            'code' => Str::slug($label, '_'),
            'label' => $label,
            'is_enabled' => true,
            'metadata' => null,
            'sort_order' => fake()->numberBetween(1, 50),
        ];
    }
}
