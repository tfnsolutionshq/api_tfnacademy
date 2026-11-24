<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MediaAsset;
use App\Models\User;

class MediaAssetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('media.view-any');
    }

    public function create(User $user): bool
    {
        return $user->can('media.upload');
    }

    public function delete(User $user, MediaAsset $mediaAsset): bool
    {
        return $user->can('media.delete');
    }
}
