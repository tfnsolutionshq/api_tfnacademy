<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ConsultationRequest;
use App\Models\User;

class ConsultationRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('consultations.view-any');
    }

    public function view(User $user, ConsultationRequest $consultation): bool
    {
        return $user->can('consultations.view');
    }

    public function update(User $user, ConsultationRequest $consultation): bool
    {
        return $user->can('consultations.update');
    }

    public function assign(User $user, ConsultationRequest $consultation): bool
    {
        return $user->can('consultations.assign');
    }

    public function export(User $user): bool
    {
        return $user->can('consultations.export');
    }
}
