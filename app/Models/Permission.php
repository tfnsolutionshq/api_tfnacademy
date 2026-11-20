<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Permission model backed by UUID primary keys.
 */
class Permission extends SpatiePermission
{
    use HasUuids;

    protected string $guard_name = 'web';
}
