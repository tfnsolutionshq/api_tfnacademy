<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\InboxType;
use App\Models\InboxRequest;
use App\Models\User;

/**
 * Each request type is governed by that area's own permissions.
 */
class InboxRequestPolicy
{
    public function viewAny(User $user): bool
    {
        foreach (InboxType::cases() as $type) {
            if ($user->can($type->viewAnyPermission())) {
                return true;
            }
        }

        return false;
    }

    public function view(User $user, InboxRequest $request): bool
    {
        return $user->can($request->type->viewPermission());
    }

    public function update(User $user, InboxRequest $request): bool
    {
        return $user->can($request->type->updatePermission());
    }

    public function assign(User $user, InboxRequest $request): bool
    {
        return $user->can($request->type->assignPermission());
    }

    public function act(User $user, InboxRequest $request, string $action): bool
    {
        // An action the type does not have is reported as invalid, to people who can see the request.
        return $user->can($request->type->actions()[$action] ?? $request->type->viewPermission());
    }
}
