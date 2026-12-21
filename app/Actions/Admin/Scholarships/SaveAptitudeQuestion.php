<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\AptitudeQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Authoring of the shared aptitude test. An edit applies to attempts started afterwards only: an attempt already
 * running was shown, and is graded against, the earlier wording (it holds its own snapshot).
 */
final class SaveAptitudeQuestion
{
    public const MAX_QUESTIONS = 50;

    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  array{prompt: string, options: list<string>, correct_index: int}  $data
     */
    public function create(User $actor, array $data): AptitudeQuestion
    {
        return DB::transaction(function () use ($actor, $data): AptitudeQuestion {
            if (AptitudeQuestion::query()->count() >= self::MAX_QUESTIONS) {
                throw ValidationException::withMessages(['prompt' => ['The test can have at most '.self::MAX_QUESTIONS.' questions.']]);
            }

            $question = AptitudeQuestion::query()->create([
                ...$this->fields($data),
                'sort_order' => ((int) AptitudeQuestion::query()->max('sort_order')) + 1,
            ]);

            $this->audit->record($actor, 'scholarships.test_question_created', $question, [], 'Added a question to the aptitude test');

            return $question;
        });
    }

    /**
     * @param  array{prompt: string, options: list<string>, correct_index: int}  $data
     */
    public function update(User $actor, AptitudeQuestion $question, array $data): AptitudeQuestion
    {
        return DB::transaction(function () use ($actor, $question, $data): AptitudeQuestion {
            $locked = AptitudeQuestion::query()->whereKey($question->getKey())->lockForUpdate()->firstOrFail();
            $locked->fill($this->fields($data));

            if (! $locked->isDirty()) {
                return $locked;
            }

            $locked->save();

            $this->audit->record($actor, 'scholarships.test_question_updated', $locked, [], 'Updated a question of the aptitude test');

            return $locked;
        });
    }

    public function delete(User $actor, AptitudeQuestion $question): void
    {
        DB::transaction(function () use ($actor, $question): void {
            AptitudeQuestion::query()->whereKey($question->getKey())->delete();

            $this->audit->record($actor, 'scholarships.test_question_deleted', null, ['question_id' => $question->id], 'Removed a question from the aptitude test');
        });
    }

    /**
     * @param  list<string>  $questionIds  every question, in the new order
     */
    public function reorder(User $actor, array $questionIds): void
    {
        DB::transaction(function () use ($actor, $questionIds): void {
            $questions = AptitudeQuestion::query()->lockForUpdate()->get()->keyBy('id');

            if (count($questionIds) !== $questions->count() || array_diff($questions->keys()->all(), $questionIds) !== []) {
                throw ValidationException::withMessages(['question_ids' => ['List every question of the test exactly once.']]);
            }

            foreach ($questionIds as $index => $id) {
                $question = $questions->get($id);

                if ($question instanceof AptitudeQuestion && $question->sort_order !== $index + 1) {
                    $question->update(['sort_order' => $index + 1]);
                }
            }

            $this->audit->record($actor, 'scholarships.test_questions_reordered', null, ['count' => count($questionIds)], 'Reordered the questions of the aptitude test');
        });
    }

    /**
     * @param  array{prompt: string, options: list<string>, correct_index: int}  $data
     * @return array{prompt: string, options: list<string>, correct_index: int}
     */
    private function fields(array $data): array
    {
        return [
            'prompt' => trim($data['prompt']),
            'options' => array_map(static fn (string $option): string => trim($option), $data['options']),
            'correct_index' => (int) $data['correct_index'],
        ];
    }
}
