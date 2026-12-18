<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Applicant\Waitlist;

use App\Actions\Applicant\Waitlist\JoinWaitlist;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Applicant\Waitlist\JoinWaitlistRequest;
use App\Http\Resources\Applicant\Waitlist\WaitlistJoinedResource;
use Illuminate\Http\JsonResponse;

class WaitlistController extends ApiController
{
    /**
     * Join a programme's waitlist. No payment.
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     */
    public function store(JoinWaitlistRequest $request, JoinWaitlist $action): JsonResponse
    {
        $programme = $action->handle($request->validated(), $request->ip(), $request->userAgent());

        return $this->created(new WaitlistJoinedResource($programme));
    }
}
