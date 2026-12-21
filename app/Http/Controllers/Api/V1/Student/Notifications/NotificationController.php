<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Notifications;

use App\Actions\Student\Notifications\ListOwnNotifications;
use App\Actions\Student\Notifications\MarkOwnNotificationsRead;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Student\Notifications\NotificationResource;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * My notifications: grades, announcements, class changes, payments, cohort placement and certificates.
 */
class NotificationController extends ApiController
{
    public function __construct(
        private readonly ListOwnNotifications $own,
        private readonly MarkOwnNotificationsRead $mark,
    ) {}

    /**
     * My notifications, newest first, with `unread_count`. `q`, `filter[read]=true|false`,
     * `filter[category]=grade|announcement|session|payment|allocation|certificate|message`, `sort=created_at|-created_at`,
     * `page`, `per_page` (default 15, max 100); anything else is 422. Requires permission: student-notifications.view.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $student = $this->student($request);
        $page = ListQuery::paginate($this->own->query($student), $request, $this->own->definition());

        return NotificationResource::collection($page)->additional(['unread_count' => $this->own->unreadCount($student)]);
    }

    /**
     * How many of my notifications are unread. Requires permission: student-notifications.view.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread_count' => $this->own->unreadCount($this->student($request))]]);
    }

    /**
     * Mark one of my notifications as read (idempotent). Someone else's or an unknown id is 404. Requires permission:
     * student-notifications.update.
     */
    public function read(string $notification, Request $request): NotificationResource
    {
        return new NotificationResource($this->mark->one($this->student($request), $notification));
    }

    /**
     * Mark all of my notifications as read. Returns how many changed. Requires permission: student-notifications.update.
     */
    public function readAll(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $count = $this->mark->all($student);

        return response()->json(['data' => ['marked' => $count, 'unread_count' => $this->own->unreadCount($student)]]);
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }
}
