<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Models\AptitudeQuestion;
use App\Support\Scholarships\AptitudeTestConfig;

/**
 * The aptitude test as staff see it: the rules and every question WITH its correct answer (staff only), and what is
 * still missing before it can be sent to an applicant.
 */
final class ShowAptitudeTest
{
    public function __construct(private readonly AptitudeTestConfig $config) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $problems = $this->config->problems();

        return [
            'minutes' => $this->config->minutes(),
            'pass_mark' => $this->config->passMark(),
            'attempts' => $this->config->attempts(),
            'ready' => $problems === [],
            'problems' => $problems,
            'questions' => $this->config->questions()->map(static fn (AptitudeQuestion $question): array => [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'options' => $question->options,
                'correct_index' => $question->correct_index,
                'sort_order' => $question->sort_order,
            ])->values()->all(),
        ];
    }
}
