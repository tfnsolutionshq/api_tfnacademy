<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Certificate;
use App\Models\User;

class CertificatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('certificates.view-any');
    }

    public function view(User $user, Certificate $certificate): bool
    {
        return $user->can('certificates.view');
    }

    public function issue(User $user): bool
    {
        return $user->can('certificates.issue');
    }

    public function revoke(User $user, Certificate $certificate): bool
    {
        return $user->can('certificates.revoke');
    }

    public function import(User $user): bool
    {
        return $user->can('certificates.import');
    }
}
