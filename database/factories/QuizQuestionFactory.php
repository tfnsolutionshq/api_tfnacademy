<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ModuleItem;
use App\Models\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<QuizQuestion>
 */
class QuizQuestionFactory extends Factory
{
    protected $model = QuizQuestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'module_item_id' => ModuleItem::factory()->quiz(),
            'prompt' => rtrim(ucfirst(fake()->words(6, true))).'?',
            'options' => ['Alpha '.Str::random(6), 'Bravo '.Str::random(6), 'Charlie '.Str::random(6), 'Delta '.Str::random(6)],
            'correct_index' => 0,
            'explanation' => 'Because of the first rule.',
            'sort_order' => 1,
        ];
    }
}
