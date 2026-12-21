<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A learner passed a quiz. Dispatched once per learner and quiz, after the grading transaction commits (a pass ends
 * further attempts, so there is never a second one).
 *
 * HOOK for the points stage (stages 14/15): nothing listens to this yet. Award points in a listener registered for
 * this event; it carries everything needed and must itself be idempotent on `attemptId`.
 */
final class QuizPassed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $enrolmentId,
        public readonly string $itemId,
        public readonly string $attemptId,
        public readonly float $percent,
    ) {}
}
