<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassroomLike>
 */
class ClassroomLikeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'classroom_post_id' => ClassroomPost::factory(),
            'user_id' => User::factory(),
        ];
    }
}
