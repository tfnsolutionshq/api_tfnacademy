<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A quiz action the learner cannot do right now. Answers 409 with a machine-readable code the front end can switch on.
 */
final class QuizException extends RuntimeException
{
    public const ATTEMPT_CLOSED = 'QUIZ_ATTEMPT_CLOSED';

    public const NO_ATTEMPTS_LEFT = 'QUIZ_NO_ATTEMPTS_LEFT';

    public const ALREADY_PASSED = 'QUIZ_ALREADY_PASSED';

    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function closed(string $message = 'This attempt is closed.'): self
    {
        return new self(self::ATTEMPT_CLOSED, $message);
    }

    public static function noAttemptsLeft(): self
    {
        return new self(self::NO_ATTEMPTS_LEFT, 'You have used every attempt for this quiz.');
    }

    public static function alreadyPassed(): self
    {
        return new self(self::ALREADY_PASSED, 'You have already passed this quiz.');
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => (object) [],
            'code' => $this->errorCode,
        ], 409);
    }
}
