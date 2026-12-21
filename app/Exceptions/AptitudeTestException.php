<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * An aptitude test action the applicant cannot do right now. Answers 409 with a machine-readable code.
 */
final class AptitudeTestException extends RuntimeException
{
    public const NOT_AVAILABLE = 'TEST_NOT_AVAILABLE';

    public const NOT_READY = 'TEST_NOT_READY';

    public const ATTEMPT_CLOSED = 'TEST_ATTEMPT_CLOSED';

    public const NO_ATTEMPTS_LEFT = 'TEST_NO_ATTEMPTS_LEFT';

    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function notAvailable(): self
    {
        return new self(self::NOT_AVAILABLE, 'The aptitude test is not available for this application.');
    }

    public static function notReady(): self
    {
        return new self(self::NOT_READY, 'The aptitude test is not ready yet. Please try again later.');
    }

    public static function closed(string $message = 'This attempt is closed.'): self
    {
        return new self(self::ATTEMPT_CLOSED, $message);
    }

    public static function noAttemptsLeft(): self
    {
        return new self(self::NO_ATTEMPTS_LEFT, 'You have used every attempt at the aptitude test.');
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
