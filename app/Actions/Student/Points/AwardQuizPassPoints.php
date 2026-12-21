<?php

declare(strict_types=1);

namespace App\Actions\Student\Points;

use App\Enums\PointSource;
use App\Events\QuizPassed;
use Throwable;

/**
 * Listener for {@see QuizPassed}: pays the quiz-pass points once per attempt. A failure here is reported but never
 * touches the learner's result.
 */
final class AwardQuizPassPoints
{
    public function __construct(private readonly AwardPoints $award) {}

    public function handle(QuizPassed $event): void
    {
        try {
            $this->award->handle($event->enrolmentId, PointSource::QuizPassed, $event->attemptId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
