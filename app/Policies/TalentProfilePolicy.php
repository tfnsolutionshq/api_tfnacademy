<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TalentProfile;
use App\Models\User;

class TalentProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('talent.view-any');
    }

    public function view(User $user, TalentProfile $talentProfile): bool
    {
        return $user->can('talent.view');
    }

    public function create(User $user): bool
    {
        return $user->can('talent.create');
    }

    public function update(User $user, TalentProfile $talentProfile): bool
    {
        return $user->can('talent.update');
    }

    public function delete(User $user, TalentProfile $talentProfile): bool
    {
        return $user->can('talent.delete');
    }

    public function publish(User $user, TalentProfile $talentProfile): bool
    {
        return $user->can('talent.publish') && $talentProfile->consent_given_at !== null;
    }
}
