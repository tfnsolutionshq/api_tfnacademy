<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AptitudeQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AptitudeQuestion>
 */
class AptitudeQuestionFactory extends Factory
{
    protected $model = AptitudeQuestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prompt' => rtrim(ucfirst(fake()->words(6, true))).'?',
            'options' => ['Alpha '.Str::random(6), 'Bravo '.Str::random(6), 'Charlie '.Str::random(6), 'Delta '.Str::random(6)],
            'correct_index' => 0,
            'sort_order' => 1,
        ];
    }
}
