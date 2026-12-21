<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Concerns;

use App\Actions\Student\Home\DeriveStudentState;
use App\Enums\ApiErrorCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The 409 a cohort screen answers when the student is not in any cohort yet. It carries the derived state so the front
 * end can send them to the right place.
 */
trait RespondsWithoutCohort
{
    protected function noActiveCohort(User $student, DeriveStudentState $state): JsonResponse
    {
        return response()->json([
            'message' => 'You are not in a cohort yet.',
            'errors' => (object) [],
            'code' => ApiErrorCode::NoActiveCohort->value,
            'state' => $state->handle($student)['state']->value,
        ], 409);
    }
}
