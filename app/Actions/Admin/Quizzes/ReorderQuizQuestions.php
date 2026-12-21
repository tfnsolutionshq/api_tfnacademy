<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quizzes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ModuleItem;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReorderQuizQuestions
{
    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  list<string>  $questionIds  every question of the quiz, in the new order
     */
    public function handle(User $actor, ModuleItem $item, array $questionIds): void
    {
        ShowQuiz::assertQuiz($item);

        DB::transaction(function () use ($actor, $item, $questionIds): void {
            $questions = QuizQuestion::query()->where('module_item_id', $item->id)->lockForUpdate()->get()->keyBy('id');

            if (count($questionIds) !== $questions->count() || array_diff($questions->keys()->all(), $questionIds) !== []) {
                throw ValidationException::withMessages(['question_ids' => ['List every question of this quiz exactly once.']]);
            }

            foreach ($questionIds as $index => $id) {
                $question = $questions->get($id);

                if ($question instanceof QuizQuestion && $question->sort_order !== $index + 1) {
                    $question->update(['sort_order' => $index + 1]);
                }
            }

            $this->audit->record($actor, 'programme.quiz_questions_reordered', $item, ['count' => count($questionIds)], "Reordered the questions of quiz \"{$item->title}\"");
        });
    }
}
