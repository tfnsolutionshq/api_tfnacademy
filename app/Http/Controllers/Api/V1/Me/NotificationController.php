<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Me;

use App\Actions\Admin\Notifications\ListNotifications;
use App\Actions\Admin\Notifications\MarkNotificationsRead;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Admin\NotificationResource;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in user's own in-app notifications. Everything is scoped to the caller.
 */
class NotificationController extends ApiController
{
    /**
     * List own notifications with `unread_count`.
     */
    public function index(Request $request, ListNotifications $list): AnonymousResourceCollection
    {
        $user = $this->user($request);

        return NotificationResource::collection(ListQuery::paginate($list->query($user), $request, $list->definition()))
            ->additional(['unread_count' => $list->unreadCount($user)]);
    }

    /**
     * Mark one as read.
     */
    public function read(Request $request, string $notification, MarkNotificationsRead $action): NotificationResource
    {
        return new NotificationResource($action->one($this->user($request), $notification));
    }

    /**
     * Mark all as read.
     */
    public function readAll(Request $request, MarkNotificationsRead $action): JsonResponse
    {
        return $this->ok(['marked' => $action->all($this->user($request))]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
