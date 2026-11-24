<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SiteSlot;
use App\Models\User;

class SiteSlotPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('media.view-any');
    }

    public function update(User $user, SiteSlot $siteSlot): bool
    {
        return $user->can('media.upload');
    }
}
