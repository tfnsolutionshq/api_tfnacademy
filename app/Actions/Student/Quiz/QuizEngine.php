<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The server-authoritative core shared by lesson quizzes and the scholarship aptitude test: how a snapshot of what the
 * learner was shown is built (options shuffled with a secure random source), how one saved answer is checked against
 * that snapshot, how the saved answers are marked and how an open attempt is shown. It knows nothing about enrolments,
 * lessons or applications: callers own the rules about who may start, when time runs out and what a result means.
 *
 * A snapshot is `['questions' => list<array{id, prompt, options, correct_position, explanation}>]`.
 */
final class QuizEngine
{
    /**
     * One question as it will be shown: options in a fresh random order, and where the correct one ended up.
     *
     * @param  list<string|int|float>  $options  in staff order
     * @return array{id: string, prompt: string, options: list<string>, correct_position: int, explanation: string|null}
     */
    public static function shuffled(string $id, string $prompt, array $options, int $correctIndex, ?string $explanation): array
    {
        /** @var list<int> $order */
        $order = array_keys($options);

        // Fisher-Yates with a secure random source.
        for ($i = count($order) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }

        $position = array_search($correctIndex, $order, true);

        return [
            'id' => $id,
            'prompt' => $prompt,
            'options' => array_values(array_map(static fn (int $original): string => (string) $options[$original], $order)),
            'correct_position' => $position === false ? 0 : (int) $position,
            'explanation' => $explanation,
        ];
    }

    /**
     * Checks that a saved answer names a question of the snapshot and one of its options.
     *
     * @param  array<string, mixed>  $snapshot
     *
     * @throws NotFoundHttpException
     * @throws ValidationException
     */
    public static function assertAnswerable(array $snapshot, string $questionId, int $position): void
    {
        foreach ($snapshot['questions'] as $candidate) {
            if ($candidate['id'] === $questionId) {
                if ($position < 0 || $position >= count($candidate['options'])) {
                    throw ValidationException::withMessages(['option' => ['Choose one of the listed options.']]);
                }

                return;
            }
        }

        throw new NotFoundHttpException;
    }

    /**
     * Marks the saved answers against the snapshot. An unanswered question is wrong. `$passPercent` is compared with
     * whole-number maths, so 70% of 3 questions is not lost to rounding.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, int>  $saved  question id => chosen position
     * @return array{total: int, correct: int, percent: float, passed: bool}
     */
    public static function mark(array $snapshot, array $saved, int $passPercent): array
    {
        $total = count($snapshot['questions']);
        $correct = 0;

        foreach ($snapshot['questions'] as $question) {
            if (isset($saved[$question['id']]) && $saved[$question['id']] === $question['correct_position']) {
                $correct++;
            }
        }

        return [
            'total' => $total,
            'correct' => $correct,
            'percent' => $total === 0 ? 0.0 : round($correct * 100 / $total, 2),
            'passed' => $total > 0 && $correct * 100 >= $passPercent * $total,
        ];
    }

    /**
     * The questions of an open attempt: prompt, options in the order shown and the saved choice. Never the correct
     * answer, an explanation or any "is correct" flag.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, int>  $saved
     * @return list<array{id: string, prompt: string, options: list<string>, selected: int|null}>
     */
    public static function open(array $snapshot, array $saved): array
    {
        return array_map(static fn (array $question): array => [
            'id' => $question['id'],
            'prompt' => $question['prompt'],
            'options' => $question['options'],
            'selected' => $saved[$question['id']] ?? null,
        ], $snapshot['questions']);
    }
}
