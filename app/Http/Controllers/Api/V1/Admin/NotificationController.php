<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Notifications\ListNotifications;
use App\Actions\Admin\Notifications\MarkNotificationsRead;
use App\Http\Resources\Admin\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The caller's own notifications. Requires permission: admin.access (own data only).
 */
class NotificationController extends AdminController
{
    public function index(Request $request, ListNotifications $listNotifications): AnonymousResourceCollection
    {
        $user = $this->actor($request);

        return $this->paginated($listNotifications->query($user), $request, $listNotifications->definition(), NotificationResource::class)
            ->additional(['meta' => ['unread_count' => $listNotifications->unreadCount($user)]]);
    }

    public function markRead(Request $request, string $notification, MarkNotificationsRead $markNotificationsRead): NotificationResource
    {
        return new NotificationResource($markNotificationsRead->one($this->actor($request), $notification));
    }

    public function markAllRead(Request $request, MarkNotificationsRead $markNotificationsRead): JsonResponse
    {
        $count = $markNotificationsRead->all($this->actor($request));

        return $this->ok(['marked_read' => $count]);
    }
}
