<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Schedule;

use App\Actions\Student\Schedule\ManageCalendarFeed;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Student\Schedule\ScheduleResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Managing my own calendar subscription feed. The feed itself is downloaded by a calendar app with no login, from the
 * secret URL (see CalendarFeedDownloadController).
 */
class CalendarFeedController extends ApiController
{
    /**
     * Is my feed on, and when was it made and last fetched. Never the secret. Requires permission: student-schedule.view.
     */
    public function show(Request $request, ManageCalendarFeed $feed): ScheduleResource
    {
        return new ScheduleResource($feed->status($this->student($request)));
    }

    /**
     * Turn the feed on, or replace its secret (the old URL stops working at once). The URL is in this response only:
     * it cannot be read again. 201 when made, 200 when replaced. Requires permission: student-schedule.view.
     */
    public function store(Request $request, ManageCalendarFeed $feed): JsonResponse
    {
        $result = $feed->issue($this->student($request), $request->ip(), $request->userAgent());

        return response()->json(['data' => ['url' => $result['url']]], $result['created'] ? 201 : 200);
    }

    /**
     * Turn the feed off. Idempotent. Requires permission: student-schedule.view.
     */
    public function destroy(Request $request, ManageCalendarFeed $feed): JsonResponse
    {
        $feed->revoke($this->student($request), $request->ip(), $request->userAgent());

        return response()->json(null, 204);
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }
}
