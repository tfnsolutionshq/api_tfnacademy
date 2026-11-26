<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ClassroomPostType;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassroomPost>
 */
class ClassroomPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cohort_id' => Cohort::factory(),
            'author_id' => User::factory(),
            'type' => ClassroomPostType::Discussion,
            'body' => fake()->sentence(12),
            'posted_as_admin' => false,
        ];
    }
}
