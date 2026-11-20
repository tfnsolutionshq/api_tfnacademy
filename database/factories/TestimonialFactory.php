<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Programme;
use App\Models\Testimonial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Testimonial>
 */
class TestimonialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_name' => fake()->firstName().' '.fake()->lastName(),
            'programme_id' => Programme::factory(),
            'programme_label' => 'Frontend Development',
            'quote' => fake()->sentence(18),
            'is_published' => true,
            'sort_order' => 0,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn (): array => [
            'is_published' => false,
        ]);
    }
}
