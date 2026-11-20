<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CorporateRequest;
use App\Models\User;

class CorporateRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('corporate-requests.view-any');
    }

    public function view(User $user, CorporateRequest $corporateRequest): bool
    {
        return $user->can('corporate-requests.view');
    }

    public function update(User $user, CorporateRequest $corporateRequest): bool
    {
        return $user->can('corporate-requests.update');
    }

    public function assign(User $user, CorporateRequest $corporateRequest): bool
    {
        return $user->can('corporate-requests.assign');
    }

    public function export(User $user): bool
    {
        return $user->can('corporate-requests.export');
    }
}
