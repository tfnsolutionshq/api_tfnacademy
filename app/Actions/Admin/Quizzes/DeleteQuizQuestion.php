<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quizzes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ModuleItem;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Removes a question. Attempts already started keep their snapshot, so history and grading are unaffected. A published
 * quiz cannot lose its last question (unpublish it first).
 */
final class DeleteQuizQuestion
{
    public function __construct(private readonly AdminAudit $audit) {}

    public function handle(User $actor, ModuleItem $item, QuizQuestion $question): void
    {
        ShowQuiz::assertQuiz($item);

        DB::transaction(function () use ($actor, $item, $question): void {
            $lockedItem = ModuleItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedItem->is_published && QuizQuestion::query()->where('module_item_id', $item->id)->count() <= 1) {
                throw new ConflictHttpException('A published quiz needs at least one question. Unpublish the quiz first.');
            }

            QuizQuestion::query()->whereKey($question->getKey())->delete();

            $this->audit->record($actor, 'programme.quiz_question_deleted', null, ['item_id' => $item->id, 'question_id' => $question->id], "Removed a question from quiz \"{$item->title}\"");
        });
    }
}
