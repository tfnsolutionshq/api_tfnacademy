<?php

declare(strict_types=1);

namespace App\Exceptions;

use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A learner asked for content in a module that has not opened for their cohort yet. Answers 409 `ITEM_LOCKED`.
 */
final class ItemLockedException extends RuntimeException
{
    public function __construct(public readonly ?CarbonInterface $opensAt)
    {
        parent::__construct('This module has not opened yet.');
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => (object) [],
            'code' => 'ITEM_LOCKED',
            'opens_at' => $this->opensAt?->toIso8601String(),
        ], 409);
    }
}
