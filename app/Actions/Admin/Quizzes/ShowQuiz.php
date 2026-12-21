<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quizzes;

use App\Enums\ItemType;
use App\Models\ModuleItem;
use App\Models\QuizQuestion;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A quiz as staff see it: the rules and every question WITH its correct answer (staff only).
 */
final class ShowQuiz
{
    /**
     * @return array<string, mixed>
     */
    public function handle(ModuleItem $item): array
    {
        self::assertQuiz($item);

        $problems = QuizReadiness::problems($item);

        return [
            'item_id' => $item->id,
            'title' => $item->title,
            'is_published' => $item->is_published,
            'time_limit_minutes' => $item->time_limit_minutes,
            'pass_percent' => $item->pass_percent,
            'max_attempts' => $item->max_attempts,
            'allow_review' => $item->allow_review,
            'ready_to_publish' => $problems === [],
            'problems' => $problems,
            'questions' => $item->questions()->get()->map(static fn (QuizQuestion $question): array => [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'options' => $question->options,
                'correct_index' => $question->correct_index,
                'explanation' => $question->explanation,
                'sort_order' => $question->sort_order,
            ])->all(),
        ];
    }

    public static function assertQuiz(ModuleItem $item): void
    {
        if ($item->type !== ItemType::Quiz) {
            throw new NotFoundHttpException;
        }
    }
}
