<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ProgrammeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProgrammeCategory>
 */
class ProgrammeCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(10, 999),
            'name' => ucwords($name),
            'icon' => 'code',
            'sort_order' => fake()->numberBetween(1, 20),
        ];
    }
}
