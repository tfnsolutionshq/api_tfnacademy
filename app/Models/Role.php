<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Role model backed by UUID primary keys.
 */
class Role extends SpatieRole
{
    use HasUuids;

    protected string $guard_name = 'web';
}
