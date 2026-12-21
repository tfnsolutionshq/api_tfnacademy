<?php

declare(strict_types=1);

namespace App\Support\Scholarships;

use App\Models\AptitudeQuestion;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * The one shared aptitude test as staff have set it: pass mark, minutes, attempts and the questions. Read by the admin
 * side (authoring, sending) and by the applicant's test, so both always agree.
 */
final class AptitudeTestConfig
{
    public function minutes(): int
    {
        return $this->integer('scholarships.test_minutes', 45);
    }

    public function passMark(): int
    {
        return $this->integer('scholarships.test_pass_mark', 70);
    }

    /** How many attempts an applicant gets (one unless staff say otherwise). */
    public function attempts(): int
    {
        return max(1, $this->integer('scholarships.test_attempts', 1));
    }

    /**
     * @return Collection<int, AptitudeQuestion>
     */
    public function questions(): Collection
    {
        return AptitudeQuestion::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * What stops the test being sent or taken. Empty = ready.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $questions = $this->questions();

        if ($questions->isEmpty()) {
            return ['The test has no questions yet.'];
        }

        $problems = [];

        foreach ($questions as $number => $question) {
            $count = count($question->options);

            if ($count < 2 || $count > 6 || ! array_key_exists($question->correct_index, $question->options)) {
                $problems[] = 'Question '.($number + 1).' needs 2 to 6 options and one correct answer.';
            }
        }

        return $problems;
    }

    private function integer(string $key, int $default): int
    {
        $value = Setting::query()->where('key', $key)->value('value');

        return is_numeric($value) ? (int) $value : $default;
    }
}
