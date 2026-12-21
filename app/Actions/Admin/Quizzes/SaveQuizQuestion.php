<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quizzes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ModuleItem;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or replaces a question. The edit applies to attempts started afterwards only; attempts already running were
 * shown, and are graded against, the earlier wording.
 */
final class SaveQuizQuestion
{
    public const MAX_QUESTIONS = 50;

    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  array{prompt: string, options: list<string>, correct_index: int, explanation?: string|null}  $data
     */
    public function create(User $actor, ModuleItem $item, array $data): QuizQuestion
    {
        ShowQuiz::assertQuiz($item);

        return DB::transaction(function () use ($actor, $item, $data): QuizQuestion {
            // Serialises concurrent additions to one quiz (the item row exists, so this is a plain row lock).
            ModuleItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            if (QuizQuestion::query()->where('module_item_id', $item->id)->count() >= self::MAX_QUESTIONS) {
                throw ValidationException::withMessages(['prompt' => ['A quiz can have at most '.self::MAX_QUESTIONS.' questions.']]);
            }

            $question = QuizQuestion::query()->create([
                'module_item_id' => $item->id,
                ...$this->fields($data),
                'sort_order' => ((int) QuizQuestion::query()->where('module_item_id', $item->id)->max('sort_order')) + 1,
            ]);

            $this->audit->record($actor, 'programme.quiz_question_created', $question, ['item_id' => $item->id], "Added a question to quiz \"{$item->title}\"");

            return $question;
        });
    }

    /**
     * @param  array{prompt: string, options: list<string>, correct_index: int, explanation?: string|null}  $data
     */
    public function update(User $actor, ModuleItem $item, QuizQuestion $question, array $data): QuizQuestion
    {
        ShowQuiz::assertQuiz($item);

        return DB::transaction(function () use ($actor, $item, $question, $data): QuizQuestion {
            $locked = QuizQuestion::query()->whereKey($question->getKey())->lockForUpdate()->firstOrFail();
            $locked->fill($this->fields($data));

            if (! $locked->isDirty()) {
                return $locked;
            }

            $locked->save();

            $this->audit->record($actor, 'programme.quiz_question_updated', $locked, ['item_id' => $item->id], "Updated a question of quiz \"{$item->title}\"");

            return $locked;
        });
    }

    /**
     * @param  array{prompt: string, options: list<string>, correct_index: int, explanation?: string|null}  $data
     * @return array{prompt: string, options: list<string>, correct_index: int, explanation: string|null}
     */
    private function fields(array $data): array
    {
        $explanation = isset($data['explanation']) ? trim($data['explanation']) : '';

        return [
            'prompt' => trim($data['prompt']),
            'options' => array_map(static fn (string $option): string => trim($option), $data['options']),
            'correct_index' => (int) $data['correct_index'],
            'explanation' => $explanation === '' ? null : $explanation,
        ];
    }
}
