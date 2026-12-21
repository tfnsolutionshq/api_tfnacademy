<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quizzes;

use App\Models\ModuleItem;
use App\Models\QuizQuestion;

/**
 * What a quiz needs before learners may see it. Used when publishing and when saving a published quiz.
 */
final class QuizReadiness
{
    /**
     * @return list<string> plain-language problems; empty when the quiz is ready
     */
    public static function problems(ModuleItem $item): array
    {
        $problems = [];

        if ($item->time_limit_minutes === null) {
            $problems[] = 'Set a time limit before publishing the quiz.';
        }

        if ($item->pass_percent === null) {
            $problems[] = 'Set a pass mark before publishing the quiz.';
        }

        if (! $item->exists || QuizQuestion::query()->where('module_item_id', $item->id)->doesntExist()) {
            $problems[] = 'Add at least one question before publishing the quiz.';
        }

        return $problems;
    }
}
