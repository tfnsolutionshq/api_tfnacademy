<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CorporateContentSection;
use App\Models\CorporateContent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CorporateContent>
 */
class CorporateContentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->words(2, true);

        return [
            'section' => CorporateContentSection::Formats,
            'key' => Str::slug($title),
            'title' => ucfirst($title),
            'description' => fake()->sentence(),
            'sort_order' => 1,
            'is_active' => true,
            'metadata' => null,
        ];
    }
}
